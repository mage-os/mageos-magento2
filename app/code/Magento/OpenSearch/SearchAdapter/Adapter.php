<?php
/**
 * Copyright 2022 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\OpenSearch\SearchAdapter;

use Magento\AdvancedSearch\Model\Client\ClientException;
use Magento\Elasticsearch\SearchAdapter\Aggregation\Builder as AggregationBuilder;
use Magento\Elasticsearch\SearchAdapter\ConnectionManager;
use Magento\Elasticsearch\SearchAdapter\QueryContainerFactory;
use Magento\Elasticsearch\SearchAdapter\ResponseFactory;
use Magento\Framework\Search\AdapterInterface;
use Magento\Framework\Search\Request\EmptyRequestDataException;
use Magento\Framework\Search\RequestInterface;
use Magento\Framework\Search\Response\QueryResponse;
use Magento\OpenSearch\Model\SearchClient;
use Magento\Search\Model\Search\PageSizeProvider;
use OpenSearch\Common\Exceptions\BadRequest400Exception;
use OpenSearch\Common\Exceptions\Missing404Exception;
use Psr\Log\LoggerInterface;

/**
 * OpenSearch Search Adapter
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class Adapter implements AdapterInterface
{
    /**
     * Mapper instance
     *
     * @var Mapper
     */
    private Mapper $mapper;

    /**
     * @var ResponseFactory
     */
    private ResponseFactory $responseFactory;

    /**
     * @var ConnectionManager
     */
    private ConnectionManager $connectionManager;

    /**
     * @var AggregationBuilder
     */
    private AggregationBuilder $aggregationBuilder;

    /**
     * @var QueryContainerFactory
     */
    private QueryContainerFactory $queryContainerFactory;

    /**
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    /**
     * @var PageSizeProvider
     */
    private PageSizeProvider $pageSizeProvider;

    /**
     * @param ConnectionManager $connectionManager
     * @param Mapper $mapper
     * @param ResponseFactory $responseFactory
     * @param AggregationBuilder $aggregationBuilder
     * @param QueryContainerFactory $queryContainerFactory
     * @param LoggerInterface $logger
     * @param PageSizeProvider $pageSizeProvider
     */
    public function __construct(
        ConnectionManager $connectionManager,
        Mapper $mapper,
        ResponseFactory $responseFactory,
        AggregationBuilder $aggregationBuilder,
        QueryContainerFactory $queryContainerFactory,
        LoggerInterface $logger,
        PageSizeProvider $pageSizeProvider
    ) {
        $this->connectionManager = $connectionManager;
        $this->mapper = $mapper;
        $this->responseFactory = $responseFactory;
        $this->aggregationBuilder = $aggregationBuilder;
        $this->queryContainerFactory = $queryContainerFactory;
        $this->logger = $logger;
        $this->pageSizeProvider = $pageSizeProvider;
    }

    /**
     * Search query
     *
     * @param RequestInterface $request
     * @return QueryResponse
     * @throws ClientException
     */
    public function query(RequestInterface $request) : QueryResponse
    {
        $client = $this->connectionManager->getConnection();
        $query = $this->mapper->buildQuery($request);
        $rawResponse = null;
        try {
            $maxPageSize = $this->pageSizeProvider->getMaxPageSize();
            if ($request->getFrom() + $request->getSize() > $maxPageSize) {
                $pit = $client->openPointInTime(
                    [
                        'index' => $query['index'],
                        'keep_alive' => '1m',
                    ]
                );
                $pitId = $pit['pit_id'];
                $query['body']['pit'] = [
                    'id' => $pitId,
                ];
                unset($query['index']);

                [$query, $rawResponse] = $this->skipToOffset($client, $query, $request->getFrom(), $maxPageSize);
                $query['body']['size'] = $request->getSize();
            }

            $rawResponse ??= $client->query($query);
        } catch (Missing404Exception|BadRequest400Exception $e) {
            $this->logger->critical($e);
            if ($e instanceof BadRequest400Exception && !$this->isRejectedQuery($e)) {
                throw new ClientException("Could not perform search query.", $e->getCode(), $e);
            }
            throw new EmptyRequestDataException("Could not perform search query.");
        } catch (\Exception $e) {
            $this->logger->critical($e);
            throw new ClientException("Could not perform search query.", $e->getCode(), $e);
        } finally {
            if (isset($pitId)) {
                $client->closePointInTime(['body' => ['pit_id' => [$pitId]]]);
            }
        }

        $rawDocuments = $rawResponse['hits']['hits'] ?? [];
        $this->aggregationBuilder->setQuery($this->queryContainerFactory->create(['query' => $query]));
        $aggregations = $this->aggregationBuilder->build($request, $rawResponse);
        $queryResponse = $this->responseFactory->create(
            [
                'documents' => $rawDocuments,
                'aggregations' => $aggregations,
                'total' => $rawResponse['hits']['total']['value'] ?? 0
            ]
        );
        return $queryResponse;
    }

    /**
     * Check whether OpenSearch answered that the query itself is invalid
     *
     * The client also throws BadRequest400Exception for the 4xx statuses that have no exception of their own, such
     * as 429 from an overloaded cluster. Only the response body in the message still tells them apart.
     *
     * @param BadRequest400Exception $exception
     * @return bool
     */
    private function isRejectedQuery(BadRequest400Exception $exception): bool
    {
        $response = json_decode($exception->getMessage(), true);

        return is_array($response) && ($response['status'] ?? null) === 400;
    }

    /**
     * Advance a point-in-time query to the offset with search_after, chunk by chunk
     *
     * A total that does not exceed the offset, or a chunk shorter than requested, means the requested page
     * is past the end. The walk then stops and returns that chunk's response with its hits removed: the
     * requested page is empty, while the total and the aggregations stay those of the whole result set.
     *
     * @param SearchClient $client
     * @param array $query
     * @param int $offset
     * @param int $maxPageSize
     * @return array{0: array, 1: array|null} advanced query, and the response when the offset is past the end
     */
    private function skipToOffset($client, array $query, int $offset, int $maxPageSize): array
    {
        $query['body']['from'] = 0;
        $processed = 0;
        while ($processed < $offset) {
            $query['body']['size'] = min($offset - $processed, $maxPageSize);
            $processed += $query['body']['size'];
            $chunk = $client->query($query);
            $hits = $chunk['hits']['hits'] ?? [];
            $total = $chunk['hits']['total']['value'] ?? PHP_INT_MAX;
            if ($total <= $offset || count($hits) < $query['body']['size']) {
                $chunk['hits']['hits'] = [];
                return [$query, $chunk];
            }
            $query['body']['search_after'] = end($hits)['sort'];
        }

        return [$query, null];
    }
}
