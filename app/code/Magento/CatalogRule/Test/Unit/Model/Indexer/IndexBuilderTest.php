<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogRule\Test\Unit\Model\Indexer;

use Magento\Catalog\Model\ProductFactory;
use Magento\Catalog\Model\ResourceModel\Indexer\ActiveTableSwitcher;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\CatalogRule\Model\Indexer\CatalogRuleInsertBatchSizeCalculator;
use Magento\CatalogRule\Model\Indexer\DynamicBatchSizeCalculator;
use Magento\CatalogRule\Model\Indexer\IndexBuilder;
use Magento\CatalogRule\Model\Indexer\IndexBuilder\ProductLoader;
use Magento\CatalogRule\Model\Indexer\IndexerTableSwapperInterface;
use Magento\CatalogRule\Model\Indexer\ProductPriceCalculator;
use Magento\CatalogRule\Model\Indexer\ReindexRuleGroupWebsite;
use Magento\CatalogRule\Model\Indexer\ReindexRuleProduct;
use Magento\CatalogRule\Model\Indexer\ReindexRuleProductPrice;
use Magento\CatalogRule\Model\Indexer\ReindexRuleProductsPrice;
use Magento\CatalogRule\Model\Indexer\RuleProductPricesPersistor;
use Magento\CatalogRule\Model\Indexer\RuleProductsSelectBuilder;
use Magento\CatalogRule\Model\ResourceModel\Rule\Collection;
use Magento\CatalogRule\Model\ResourceModel\Rule\CollectionFactory;
use Magento\CatalogRule\Model\ResourceModel\Rule\RuleIdProvider;
use Magento\CatalogRule\Model\RuleFactory;
use Magento\Customer\Api\GroupExcludedWebsiteRepositoryInterface;
use Magento\Eav\Model\Config;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Ddl\Table;
use Magento\Framework\DB\Select;
use Magento\Framework\Indexer\IndexerInterface;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Stdlib\DateTime;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class IndexBuilderTest extends TestCase
{
    /**
     * @var CollectionFactory|MockObject
     */
    private $collectionFactory;

    /**
     * @var ResourceConnection|MockObject
     */
    private $resource;

    /**
     * @var IndexerRegistry|MockObject
     */
    private $indexerRegistry;

    /**
     * @var IndexBuilder
     */
    private $builder;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->resource = $this->createMock(ResourceConnection::class);
        $connection = $this->createMock(AdapterInterface::class);
        $this->resource->method('getConnection')->willReturn($connection);
        $this->indexerRegistry = $this->createMock(IndexerRegistry::class);
        $this->collectionFactory = $this->createMock(CollectionFactory::class);
        $this->builder = new IndexBuilder(
            $this->collectionFactory,
            $this->createMock(PriceCurrencyInterface::class),
            $this->resource,
            $this->createMock(StoreManagerInterface::class),
            $this->createMock(LoggerInterface::class),
            $this->createMock(Config::class),
            $this->createMock(DateTime::class),
            $this->createMock(DateTime\DateTime::class),
            $this->createMock(ProductFactory::class),
            2000,
            $this->createMock(ProductPriceCalculator::class),
            $this->createMock(ReindexRuleProduct::class),
            $this->createMock(ReindexRuleGroupWebsite::class),
            $this->createMock(RuleProductsSelectBuilder::class),
            $this->createMock(ReindexRuleProductPrice::class),
            $this->createMock(RuleProductPricesPersistor::class),
            $this->createMock(ActiveTableSwitcher::class),
            $this->createMock(ProductLoader::class),
            $this->createMock(IndexerTableSwapperInterface::class),
            $this->createMock(TimezoneInterface::class),
            $this->createMock(ProductCollectionFactory::class),
            $this->indexerRegistry,
            $this->createMock(ReindexRuleProductsPrice::class),
            2000,
            $this->createMock(DynamicBatchSizeCalculator::class),
            $this->createMock(CatalogRuleInsertBatchSizeCalculator::class),
            $this->createMock(RuleIdProvider::class),
            $this->createMock(RuleFactory::class),
            $this->createMock(GroupExcludedWebsiteRepositoryInterface::class),
        );
    }

    /**
     * Verifies that rows are counted only up to the limit that decides between the two cleanup strategies.
     *
     * @param int $rowsToDelete
     * @param int|null $expectedLimit
     * @param int $rowsCount
     * @param bool $isTableSwapped
     */
    #[DataProvider('cleanupStrategyDataProvider')]
    public function testCleanupStrategy(
        int $rowsToDelete,
        ?int $expectedLimit,
        int $rowsCount,
        bool $isTableSwapped
    ): void {
        $ruleCollection = $this->createMock(Collection::class);
        $ruleCollection->method('addFieldToFilter')->willReturnSelf();
        $ruleCollection->method('getItems')->willReturn([]);
        $this->collectionFactory->method('create')->willReturn($ruleCollection);
        $this->resource->method('getTableName')->willReturnArgument(0);

        $limits = [];
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $select->method('limit')->willReturnCallback(
            function (int $limit) use (&$limits, $select): Select {
                $limits[] = $limit;
                return $select;
            }
        );
        $connection = $this->resource->getConnection();
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturnOnConsecutiveCalls($rowsToDelete, $rowsCount);
        $connection->method('createTableByDdl')->willReturn($this->createMock(Table::class));
        $connection->expects($isTableSwapped ? $this->once() : $this->never())->method('renameTablesBatch');

        $indexer = $this->createMock(IndexerInterface::class);
        $indexer->method('isScheduled')->willReturn(true);
        $this->indexerRegistry->method('get')->willReturn($indexer);

        $this->builder->reindexByIds([11, 22]);

        $this->assertSame($expectedLimit === null ? [] : [$expectedLimit], $limits);
    }

    /**
     * @return array
     */
    public static function cleanupStrategyDataProvider(): array
    {
        return [
            'nothing to delete' => [0, null, 0, false],
            'exactly a quarter' => [10, 40, 40, false],
            'more than a quarter' => [10, 40, 39, true],
            'table emptied in the meantime' => [10, 40, 0, false],
        ];
    }
}
