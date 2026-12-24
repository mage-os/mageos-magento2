<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Elasticsearch\Test\Unit\ElasticAdapter\SearchAdapter\Aggregation;

use Magento\AdvancedSearch\Model\Client\ClientInterface;
use Magento\Elasticsearch\ElasticAdapter\SearchAdapter\Aggregation\Interval;
use Magento\Elasticsearch\Model\Adapter\FieldMapperInterface;
use Magento\Elasticsearch\Model\Config;
use Magento\Elasticsearch\SearchAdapter\ConnectionManager;
use Magento\Elasticsearch\SearchAdapter\SearchIndexNameResolver;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IntervalTest extends TestCase
{
    use MockCreationTrait;

    /**
     * Search query of page 3 of a listing
     */
    private const LISTING_QUERY = [
        'index' => 'catalog_product_1',
        'body' => [
            'from' => 24,
            'size' => 12,
            'stored_fields' => '_none_',
            'sort' => [['position_category_4' => ['order' => 'asc']]],
            'search_after' => [24],
            'query' => ['bool' => ['must' => [['term' => ['category_ids' => 4]]]]],
        ],
    ];

    /**
     * @var array[]
     */
    private array $sentQueries = [];

    /**
     * @param float[] $expected
     * @param int $limit
     * @param int|null $offset
     * @param float|null $lower
     * @param float|null $upper
     * @return void
     */
    #[DataProvider('loadDataProvider')]
    public function testLoad(array $expected, int $limit, ?int $offset, ?float $lower, ?float $upper): void
    {
        $interval = $this->createInterval([[10.0, 2], [15.5, 1], [20.0, 3]]);

        $this->assertSame($expected, $interval->load($limit, $offset, $lower, $upper));
    }

    /**
     * @return array
     */
    public static function loadDataProvider(): array
    {
        return [
            'all prices, one per product' => [[10.0, 10.0, 15.5, 20.0, 20.0, 20.0], 10, null, null, null],
            'part of the products' => [[10.0, 15.5, 20.0], 3, 1, null, null],
            'lower limit is included' => [[15.5, 20.0], 2, 0, 15.5, null],
            'upper limit is excluded' => [[10.0, 10.0, 15.5], 10, 0, null, 20.0],
            'offset counts from the lower limit' => [[20.0], 1, 1, 15.5, null],
            'offset past the last product' => [[], 5, 6, null, null],
            'no products between the limits' => [[], 5, 0, 16.0, 19.0],
        ];
    }

    public function testLoadPrevious(): void
    {
        $interval = $this->createInterval([[10.0, 2], [15.5, 1], [20.0, 3]]);

        $this->assertSame([15.5, 20.0], $interval->loadPrevious(20.0, 4));
        $this->assertSame([15.5, 20.0], $interval->loadPrevious(20.0, 2, 15.5));
        $this->assertFalse($interval->loadPrevious(10.0, 4));
    }

    public function testLoadNext(): void
    {
        $interval = $this->createInterval([[10.0, 2], [15.5, 1], [20.0, 3]]);

        $this->assertSame([10.0, 15.5], $interval->loadNext(10.0, 5));
        $this->assertSame([10.0, 10.0, 15.5], $interval->loadNext(10.0, 5, 20.0));
        $this->assertFalse($interval->loadNext(20.0, 5));
    }

    public function testPricesOfTheWholeListingAreReadOnceWithoutResultWindow(): void
    {
        $interval = $this->createInterval([[10.0, 20000], [20.0, 500]]);

        $this->assertSame([10.0, 20.0], $interval->load(2, 19999));
        $this->assertSame([10.0, 20.0], $interval->loadPrevious(20.0, 20001));

        $this->assertCount(1, $this->sentQueries);
        $this->assertSame('catalog_product_1', $this->sentQueries[0]['index']);
        $body = $this->sentQueries[0]['body'];
        $this->assertSame(self::LISTING_QUERY['body']['query'], $body['query']);
        $this->assertSame(0, $body['size']);
        $this->assertSame([], array_intersect(['from', 'sort', 'search_after'], array_keys($body)));
        $this->assertSame(
            [['price' => ['terms' => ['field' => 'price_0_1']]]],
            $body['aggregations']['prices']['composite']['sources']
        );
    }

    public function testManyDistinctPricesAreReadInSeveralQueries(): void
    {
        $prices = array_map(static fn (int $price) => [(float)$price, 1], range(1, 20500));
        $interval = $this->createInterval($prices);

        $this->assertSame([10000.0, 10001.0], $interval->load(2, 9999));
        $this->assertSame([20500.0], $interval->load(5, 20499));
        $this->assertSame(
            [null, ['price' => 10000.0], ['price' => 20000.0]],
            array_map(
                static fn (array $query) => $query['body']['aggregations']['prices']['composite']['after'] ?? null,
                $this->sentQueries
            )
        );
    }

    public function testPricesOfTheEntitiesAreReadWithoutQuery(): void
    {
        $interval = $this->createInterval([[10.0, 2]], null);

        $this->assertSame([10.0, 10.0], $interval->load(5));
        $this->assertSame('catalog_product_1', $this->sentQueries[0]['index']);
        $this->assertSame(
            ['bool' => ['filter' => ['terms' => ['_id' => [7, 8]]]]],
            $this->sentQueries[0]['body']['query']
        );
    }

    /**
     * Interval on an index with the given prices
     *
     * @param array[] $prices list of [price, number of products], ordered by price
     * @param array|null $query
     * @return Interval
     */
    private function createInterval(array $prices, ?array $query = self::LISTING_QUERY): Interval
    {
        $client = $this->createPartialMockWithReflection(ClientInterface::class, ['testConnection', 'query']);
        $client->method('query')->willReturnCallback(function (array $query) use ($prices) {
            $this->sentQueries[] = $query;
            return ['aggregations' => ['prices' => $this->aggregate($prices, $query)]];
        });
        $connectionManager = $this->createStub(ConnectionManager::class);
        $connectionManager->method('getConnection')->willReturn($client);
        $indexNameResolver = $this->createStub(SearchIndexNameResolver::class);
        $indexNameResolver->method('getIndexName')->willReturn('catalog_product_1');

        return new Interval(
            $connectionManager,
            $this->createStub(FieldMapperInterface::class),
            $this->createStub(Config::class),
            $indexNameResolver,
            'price_0_1',
            '1',
            [7, 8],
            $query
        );
    }

    /**
     * Answer a composite aggregation as the search engine does
     *
     * @param array[] $prices
     * @param array $query
     * @return array
     */
    private function aggregate(array $prices, array $query): array
    {
        $composite = $query['body']['aggregations']['prices']['composite'];
        $after = $composite['after']['price'] ?? null;
        $prices = array_filter($prices, static fn (array $price) => $after === null || $price[0] > $after);
        $buckets = array_map(
            static fn (array $price) => ['key' => ['price' => $price[0]], 'doc_count' => $price[1]],
            array_slice($prices, 0, $composite['size'])
        );

        return ['buckets' => $buckets] + ($buckets ? ['after_key' => end($buckets)['key']] : []);
    }
}
