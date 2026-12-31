<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Elasticsearch\ElasticAdapter\SearchAdapter\Aggregation;

use Magento\Framework\Search\Dynamic\IntervalInterface;
use Magento\Elasticsearch\SearchAdapter\ConnectionManager;
use Magento\Elasticsearch\Model\Adapter\FieldMapperInterface;
use Magento\Elasticsearch\Model\Config;
use Magento\Elasticsearch\SearchAdapter\SearchIndexNameResolver;
use Magento\CatalogSearch\Model\Indexer\Fulltext;

/**
 * Aggregate price intervals for search query result.
 * @deprecated Elasticsearch is no longer supported by Adobe
 * @see this class will be responsible for ES only
 */
class Interval implements IntervalInterface
{
    /**
     * Minimal possible value
     */
    private const DELTA = 0.005;

    /**
     * Number of distinct prices to read with one query
     */
    private const PRICES_PER_QUERY = 10000;

    /**
     * @var ConnectionManager
     */
    private $connectionManager;

    /**
     * @var FieldMapperInterface
     */
    private $fieldMapper;

    /**
     * @var Config
     */
    private $clientConfig;

    /**
     * @var string
     */
    private $fieldName;

    /**
     * @var string
     */
    private $storeId;

    /**
     * @var array
     */
    private $entityIds;

    /**
     * @var SearchIndexNameResolver
     */
    private $searchIndexNameResolver;

    /**
     * @var array|null
     */
    private $query;

    /**
     * @var array[]|null
     */
    private $prices;

    /**
     * @param ConnectionManager $connectionManager
     * @param FieldMapperInterface $fieldMapper
     * @param Config $clientConfig
     * @param SearchIndexNameResolver $searchIndexNameResolver
     * @param string $fieldName
     * @param string $storeId
     * @param array $entityIds
     * @param array|null $query search query of the listing. Without it, the prices of the given entities are used
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     */
    public function __construct(
        ConnectionManager $connectionManager,
        FieldMapperInterface $fieldMapper,
        Config $clientConfig,
        SearchIndexNameResolver $searchIndexNameResolver,
        string $fieldName,
        string $storeId,
        array $entityIds,
        ?array $query = null
    ) {
        $this->connectionManager = $connectionManager;
        $this->fieldMapper = $fieldMapper;
        $this->clientConfig = $clientConfig;
        $this->fieldName = $fieldName;
        $this->storeId = $storeId;
        $this->entityIds = $entityIds;
        $this->searchIndexNameResolver = $searchIndexNameResolver;
        $this->query = $query;
    }

    /**
     * @inheritdoc
     */
    public function load($limit, $offset = null, $lower = null, $upper = null)
    {
        return $this->slice($this->getPricesBetween($lower, $upper), (int)$offset, (int)$limit);
    }

    /**
     * @inheritdoc
     */
    public function loadPrevious($data, $index, $lower = null)
    {
        $offset = $this->countProducts($this->getPricesBetween($lower, $data));
        if (!$offset) {
            return false;
        }

        return $this->load($index - $offset + 1, $offset - 1, $lower);
    }

    /**
     * @inheritdoc
     */
    public function loadNext($data, $rightIndex, $upper = null)
    {
        $prices = $this->getPricesBetween($data, $upper);
        $higherPrices = array_filter($prices, static fn (array $price) => $price[0] > $data + self::DELTA);
        $offset = $this->countProducts($higherPrices);
        if (!$offset) {
            return false;
        }

        // The index counts from the highest price: leave out $offset - 1 products there, take those before them
        $end = $this->countProducts($prices) - $offset + 1;
        $start = max(0, $end - ($rightIndex - $offset + 1));

        return $this->slice($prices, (int)$start, (int)($end - $start));
    }

    /**
     * Get the prices from the lower limit up to, but not including, the upper limit
     *
     * @param float|null $lower
     * @param float|null $upper
     * @return array[] list of [price, number of products], ordered by price
     */
    private function getPricesBetween($lower, $upper): array
    {
        return array_filter(
            $this->getPrices(),
            static fn (array $price) => ($lower === null || $price[0] >= $lower - self::DELTA)
                && ($upper === null || $price[0] < $upper - self::DELTA)
        );
    }

    /**
     * Get the number of products with the given prices
     *
     * @param array[] $prices
     * @return int
     */
    private function countProducts(array $prices): int
    {
        return array_sum(array_column($prices, 1));
    }

    /**
     * Get one price per product, for a part of the products ordered by price
     *
     * @param array[] $prices
     * @param int $offset
     * @param int $limit
     * @return float[]
     */
    private function slice(array $prices, int $offset, int $limit): array
    {
        $parts = [];
        foreach ($prices as [$price, $count]) {
            if ($limit <= 0) {
                break;
            }
            $skipped = min($offset, $count);
            $taken = min($limit, $count - $skipped);
            $offset -= $skipped;
            $limit -= $taken;
            $parts[] = array_fill(0, $taken, $price);
        }

        return array_merge([], ...$parts);
    }

    /**
     * Read the distinct prices of all products of the listing, with the number of products for each
     *
     * An aggregation isn't subject to the result window, which limits from + size of a search to 10,000 products.
     *
     * @return array[] list of [price, number of products], ordered by price
     */
    private function getPrices(): array
    {
        if ($this->prices !== null) {
            return $this->prices;
        }

        $composite = [
            'size' => self::PRICES_PER_QUERY,
            'sources' => [['price' => ['terms' => ['field' => $this->fieldName]]]],
        ];
        $query = $this->query ?? $this->getEntitiesQuery();
        unset($query['body']['from'], $query['body']['sort'], $query['body']['search_after']);
        $query['body']['size'] = 0;

        $prices = [];
        do {
            $query['body']['aggregations'] = ['prices' => ['composite' => $composite]];
            $result = $this->connectionManager->getConnection()->query($query)['aggregations']['prices'] ?? [];
            $buckets = $result['buckets'] ?? [];
            foreach ($buckets as $bucket) {
                $prices[] = [(float)$bucket['key']['price'], (int)$bucket['doc_count']];
            }
            $composite['after'] = $result['after_key'] ?? null;
        } while ($composite['after'] !== null && count($buckets) === self::PRICES_PER_QUERY);

        return $this->prices = $prices;
    }

    /**
     * Get a query for the given entities
     *
     * @return array
     */
    private function getEntitiesQuery(): array
    {
        return [
            'index' => $this->searchIndexNameResolver->getIndexName($this->storeId, Fulltext::INDEXER_ID),
            'type' => $this->clientConfig->getEntityType(),
            'body' => [
                'query' => [
                    'bool' => [
                        'filter' => [
                            'terms' => [
                                '_id' => $this->entityIds,
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
