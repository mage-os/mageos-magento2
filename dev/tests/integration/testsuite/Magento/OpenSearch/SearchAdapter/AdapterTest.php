<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\OpenSearch\SearchAdapter;

use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Test\Fixture\Category as CategoryFixture;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\DataObject;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Search\Request\Builder;
use Magento\Framework\Search\Response\QueryResponse;
use Magento\Search\Model\Search\PageSizeProvider;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pages past the max page size, which the adapter reads with a point in time
 */
class AdapterTest extends TestCase
{
    /**
     * Max page size of the adapter under test, so that five products are enough for a deep page
     */
    private const MAX_PAGE_SIZE = 2;

    /**
     * @var ObjectManagerInterface
     */
    private ObjectManagerInterface $objectManager;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
    }

    /**
     * A page past the max page size needs further queries for the price ranges, with the same point in time
     *
     * @param int $from
     * @param string[] $expectedProducts
     * @return void
     */
    #[
        DbIsolation(false),
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, ['price' => 10, 'category_ids' => ['$category.id$']], 'product1'),
        DataFixture(ProductFixture::class, ['price' => 20, 'category_ids' => ['$category.id$']], 'product2'),
        DataFixture(ProductFixture::class, ['price' => 30, 'category_ids' => ['$category.id$']], 'product3'),
        DataFixture(ProductFixture::class, ['price' => 40, 'category_ids' => ['$category.id$']], 'product4'),
        DataFixture(ProductFixture::class, ['price' => 50, 'category_ids' => ['$category.id$']], 'product5'),
        DataProvider('deepPageDataProvider')
    ]
    public function testDeepPageHasTheAggregationsOfTheFirstPage(int $from, array $expectedProducts): void
    {
        $firstPage = $this->queryCategory(0);
        $deepPage = $this->queryCategory($from);

        $this->assertSame($this->getFixtureIds($expectedProducts), $this->getDocumentIds($deepPage));
        $this->assertSame(5, $deepPage->getTotal());
        $this->assertSame(
            ['10_20' => 1, '20_30' => 1, '30_40' => 1, '40_50' => 1, '50_60' => 1],
            $this->getBucketCounts($firstPage, 'price_bucket')
        );
        foreach (['price_bucket', 'category_bucket'] as $bucket) {
            $this->assertSame(
                $this->getBucketCounts($firstPage, $bucket),
                $this->getBucketCounts($deepPage, $bucket)
            );
        }
    }

    /**
     * @return array
     */
    public static function deepPageDataProvider(): array
    {
        return [
            'second page' => [2, ['product3', 'product4']],
            'last page' => [4, ['product5']],
        ];
    }

    /**
     * Read one page of the fixture category in ascending price order
     *
     * @param int $from
     * @return QueryResponse
     */
    private function queryCategory(int $from): QueryResponse
    {
        $categoryId = $this->getFixture('category')->getId();
        $builder = $this->objectManager->create(Builder::class);
        $builder->setRequestName('catalog_view_container');
        $builder->bindDimension('scope', $this->objectManager->get(StoreManagerInterface::class)->getStore()->getId());
        $builder->bind('category_ids', $categoryId);
        $builder->bind('category_ids_to_aggregate', [$categoryId]);
        $builder->bind('visibility', [Visibility::VISIBILITY_IN_CATALOG, Visibility::VISIBILITY_BOTH]);
        $builder->bind('price_dynamic_algorithm', 'auto');
        $builder->setFrom($from);
        $builder->setSize(self::MAX_PAGE_SIZE);
        $builder->setSort(['price' => 'ASC', 'entity_id' => 'ASC']);

        $pageSizeProvider = $this->objectManager->create(
            PageSizeProvider::class,
            ['pageSizeBySearchEngine' => ['opensearch' => self::MAX_PAGE_SIZE]]
        );

        return $this->objectManager->create(Adapter::class, ['pageSizeProvider' => $pageSizeProvider])
            ->query($builder->create());
    }

    /**
     * @param QueryResponse $response
     * @return int[]
     */
    private function getDocumentIds(QueryResponse $response): array
    {
        return array_map(static fn ($document) => (int)$document->getId(), iterator_to_array($response));
    }

    /**
     * @param QueryResponse $response
     * @param string $bucketName
     * @return int[] count by value
     */
    private function getBucketCounts(QueryResponse $response, string $bucketName): array
    {
        $counts = [];
        foreach ($response->getAggregations()->getBucket($bucketName)->getValues() as $value) {
            $counts[$value->getValue()] = (int)$value->getMetrics()['count'];
        }

        return $counts;
    }

    /**
     * @param string[] $names
     * @return int[]
     */
    private function getFixtureIds(array $names): array
    {
        return array_map(fn (string $name) => (int)$this->getFixture($name)->getId(), $names);
    }

    /**
     * @param string $name
     * @return DataObject
     */
    private function getFixture(string $name): DataObject
    {
        return DataFixtureStorageManager::getStorage()->get($name);
    }
}
