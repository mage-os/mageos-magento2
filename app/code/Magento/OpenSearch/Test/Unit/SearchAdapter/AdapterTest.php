<?php
/**
 * Copyright 2025 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\OpenSearch\Test\Unit\SearchAdapter;

use Magento\AdvancedSearch\Model\Client\ClientException;
use Magento\Elasticsearch\SearchAdapter\Aggregation\Builder as AggregationBuilder;
use Magento\Elasticsearch\SearchAdapter\ConnectionManager;
use Magento\Elasticsearch\SearchAdapter\QueryContainer;
use Magento\Elasticsearch\SearchAdapter\QueryContainerFactory;
use Magento\Elasticsearch\SearchAdapter\ResponseFactory;
use Magento\Framework\Search\Request\EmptyRequestDataException;
use Magento\Framework\Search\RequestInterface;
use Magento\Framework\Search\Response\QueryResponse;
use Magento\OpenSearch\Model\SearchClient;
use Magento\OpenSearch\SearchAdapter\Adapter;
use Magento\OpenSearch\SearchAdapter\Mapper;
use Magento\Search\Model\Search\PageSizeProvider;
use OpenSearch\Common\Exceptions\BadRequest400Exception;
use OpenSearch\Common\Exceptions\Missing404Exception;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class AdapterTest extends TestCase
{
    /**
     * Mapper instance
     *
     * @var Mapper|MockObject
     */
    private Mapper $mapper;

    /**
     * @var ResponseFactory|MockObject
     */
    private ResponseFactory $responseFactory;

    /**
     * @var ConnectionManager|MockObject
     */
    private ConnectionManager $connectionManager;

    /**
     * @var AggregationBuilder|MockObject
     */
    private AggregationBuilder $aggregationBuilder;

    /**
     * @var QueryContainerFactory|MockObject
     */
    private QueryContainerFactory $queryContainerFactory;

    /**
     * @var LoggerInterface|MockObject
     */
    private LoggerInterface $logger;

    /**
     * @var PageSizeProvider|MockObject
     */
    private PageSizeProvider $pageSizeProvider;

    /**
     * @var Adapter
     */
    private Adapter $adapter;

    /**
     * @var RequestInterface|MockObject
     */
    private RequestInterface $request;

    protected function setUp(): void
    {
        $this->mapper = $this->createMock(Mapper::class);
        $this->responseFactory = $this->createMock(ResponseFactory::class);
        $this->connectionManager = $this->createMock(ConnectionManager::class);
        $this->aggregationBuilder = $this->createMock(AggregationBuilder::class);
        $this->queryContainerFactory = $this->createMock(QueryContainerFactory::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->pageSizeProvider = $this->createMock(PageSizeProvider::class);

        $this->adapter = new Adapter(
            $this->connectionManager,
            $this->mapper,
            $this->responseFactory,
            $this->aggregationBuilder,
            $this->queryContainerFactory,
            $this->logger,
            $this->pageSizeProvider
        );
    }

    /**
     * @param $exception
     * @param $throws
     * @return void
     * @throws ClientException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    #[DataProvider('exceptionDataProvider')]
    public function testQuery($exception, $throws): void
    {
        $request = $this->createMock(RequestInterface::class);
        $query = ['query'];
        $client = $this->createMock(SearchClient::class);
        $client->expects($this->once())->method('query')->willThrowException(new $exception('error'));
        $this->connectionManager->expects($this->once())->method('getConnection')->willReturn($client);
        $this->mapper->expects($this->once())->method('buildQuery')->with($request)->willReturn($query);

        $this->expectException($throws);
        $this->adapter->query($request);
    }

    /**
     * @return \class-string[][]
     */
    public static function exceptionDataProvider(): array
    {
        return [
            'missing_exception' => [
                'exception' => Missing404Exception::class,
                'throws' => EmptyRequestDataException::class
            ],
            'bad_request_exception' => [
                'exception' => BadRequest400Exception::class,
                'throws' => EmptyRequestDataException::class
            ],
            'client_exception' => [
                'exception' => \Exception::class,
                'throws' => ClientException::class
            ],
        ];
    }

    /**
     * @param int $from
     * @return void
     */
    #[DataProvider('pastLastResultOffsetProvider')]
    public function testQueryPastLastResultStopsAfterFirstQueryAndReturnsEmptyPage(int $from): void
    {
        $client = $this->prepareDeepPagingClient($from);
        $client->expects($this->once())
            ->method('query')
            ->willReturn($this->buildRawResponse([[1], [2]], 4));
        $this->expectQueryResponse([], 4);

        $this->adapter->query($this->request);
    }

    /**
     * @return array
     */
    public static function pastLastResultOffsetProvider(): array
    {
        return [
            'offset right after the last result' => [4],
            'offset far past the last result' => [100000000],
        ];
    }

    public function testQueryStopsWalkAtShortChunkWhenTotalIsMissing(): void
    {
        $client = $this->prepareDeepPagingClient(6);
        $sentQueries = [];
        $client->expects($this->exactly(2))
            ->method('query')
            ->willReturnCallback(function (array $query) use (&$sentQueries) {
                $sentQueries[] = $query;
                return count($sentQueries) === 1
                    ? $this->buildRawResponse([[1], [2]])
                    : $this->buildRawResponse([[3]]);
            });
        $this->expectQueryResponse([], 0);

        $this->adapter->query($this->request);

        $this->assertSame([2], $sentQueries[1]['body']['search_after']);
    }

    public function testQueryWithinResultsWalksToOffset(): void
    {
        $client = $this->prepareDeepPagingClient(4);
        $sentQueries = [];
        $client->expects($this->exactly(3))
            ->method('query')
            ->willReturnCallback(function (array $query) use (&$sentQueries) {
                $sentQueries[] = $query;
                $sorts = [1 => [[1], [2]], 2 => [[3], [4]], 3 => [[5], [6]]];
                return $this->buildRawResponse($sorts[count($sentQueries)], 6);
            });
        $this->expectQueryResponse([['sort' => [5]], ['sort' => [6]]], 6);

        $this->adapter->query($this->request);

        $this->assertSame([4], $sentQueries[2]['body']['search_after']);
        $this->assertSame(2, $sentQueries[2]['body']['size']);
    }

    /**
     * Dynamic aggregations, such as the price ranges, search with the point in time of the page
     *
     * @return void
     */
    public function testPointInTimeStaysOpenUntilAggregationsAreBuilt(): void
    {
        $calls = [];
        $client = $this->prepareDeepPagingClient(4);
        $client->method('query')->willReturn($this->buildRawResponse([[1], [2]], 6));
        $client->method('closePointInTime')->willReturnCallback(function () use (&$calls) {
            $calls[] = 'close point in time';
            return [];
        });
        $this->aggregationBuilder->expects($this->once())
            ->method('build')
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'build aggregations';
                return [];
            });
        $this->responseFactory->method('create')->willReturn($this->createStub(QueryResponse::class));

        $this->adapter->query($this->request);

        $this->assertSame(['build aggregations', 'close point in time'], $calls);
    }

    public function testPointInTimeIsClosedWhenAggregationFails(): void
    {
        $client = $this->prepareDeepPagingClient(4);
        $client->method('query')->willReturn($this->buildRawResponse([[1], [2]], 6));
        $this->aggregationBuilder->method('build')->willThrowException(new \LogicException('Aggregation failed'));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Aggregation failed');
        $this->adapter->query($this->request);
    }

    public function testPointInTimeIsClosedWhenSearchFails(): void
    {
        $client = $this->prepareDeepPagingClient(4);
        $client->method('query')->willThrowException(new \RuntimeException('Search failed'));
        $this->aggregationBuilder->expects($this->never())->method('build');

        $this->expectException(ClientException::class);
        $this->adapter->query($this->request);
    }

    /**
     * Client mock for a point-in-time walk with page size 2 and max page size 2
     *
     * @param int $from
     * @return SearchClient|MockObject
     */
    private function prepareDeepPagingClient(int $from): SearchClient
    {
        $this->request = $this->createMock(RequestInterface::class);
        $this->request->method('getFrom')->willReturn($from);
        $this->request->method('getSize')->willReturn(2);
        $this->pageSizeProvider->method('getMaxPageSize')->willReturn(2);
        $this->mapper->method('buildQuery')->willReturn(['index' => 'catalog', 'body' => []]);
        $this->queryContainerFactory->method('create')->willReturn($this->createStub(QueryContainer::class));

        $client = $this->createMock(SearchClient::class);
        $client->expects($this->once())->method('openPointInTime')->willReturn(['pit_id' => 'pit']);
        $client->expects($this->once())->method('closePointInTime')->willReturn([]);
        $this->connectionManager->method('getConnection')->willReturn($client);

        return $client;
    }

    /**
     * @param array $sorts
     * @param int|null $total
     * @return array
     */
    private function buildRawResponse(array $sorts, ?int $total = null): array
    {
        $hits = [];
        foreach ($sorts as $sort) {
            $hits[] = ['sort' => $sort];
        }

        return ['hits' => ['hits' => $hits, 'total' => ['value' => $total]]];
    }

    /**
     * @param array $documents
     * @param int $total
     * @return void
     */
    private function expectQueryResponse(array $documents, int $total): void
    {
        $this->aggregationBuilder->method('build')->willReturn([]);
        $this->responseFactory->expects($this->once())
            ->method('create')
            ->with(['documents' => $documents, 'aggregations' => [], 'total' => $total])
            ->willReturn($this->createStub(QueryResponse::class));
    }
}
