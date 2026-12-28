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
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class IndexBuilderTest extends TestCase
{
    /**
     * @var CollectionFactory|Stub
     */
    private $collectionFactory;

    /**
     * @var ResourceConnection|Stub
     */
    private $resource;

    /**
     * @var IndexerRegistry|Stub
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
        $this->resource = $this->createStub(ResourceConnection::class);
        $connection = $this->createMock(AdapterInterface::class);
        $this->resource->method('getConnection')->willReturn($connection);
        $this->indexerRegistry = $this->createStub(IndexerRegistry::class);
        $this->collectionFactory = $this->createStub(CollectionFactory::class);
        $this->builder = new IndexBuilder(
            $this->collectionFactory,
            $this->createStub(PriceCurrencyInterface::class),
            $this->resource,
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(LoggerInterface::class),
            $this->createStub(Config::class),
            $this->createStub(DateTime::class),
            $this->createStub(DateTime\DateTime::class),
            $this->createStub(ProductFactory::class),
            2000,
            $this->createStub(ProductPriceCalculator::class),
            $this->createStub(ReindexRuleProduct::class),
            $this->createStub(ReindexRuleGroupWebsite::class),
            $this->createStub(RuleProductsSelectBuilder::class),
            $this->createStub(ReindexRuleProductPrice::class),
            $this->createStub(RuleProductPricesPersistor::class),
            $this->createStub(ActiveTableSwitcher::class),
            $this->createStub(ProductLoader::class),
            $this->createStub(IndexerTableSwapperInterface::class),
            $this->createStub(TimezoneInterface::class),
            $this->createStub(ProductCollectionFactory::class),
            $this->indexerRegistry,
            $this->createStub(ReindexRuleProductsPrice::class),
            2000,
            $this->createStub(DynamicBatchSizeCalculator::class),
            $this->createStub(CatalogRuleInsertBatchSizeCalculator::class),
            $this->createStub(RuleIdProvider::class),
            $this->createStub(RuleFactory::class),
            $this->createStub(GroupExcludedWebsiteRepositoryInterface::class),
        );
    }

    /**
     * Verifies which cleanup strategy is used and that the table is read only up to the row that decides it.
     *
     * @param int $rowsToDelete
     * @param int $rowsCount
     * @param array $expectedLimits
     * @param bool $isTableSwapped
     */
    #[DataProvider('cleanupStrategyDataProvider')]
    public function testCleanupStrategy(
        int $rowsToDelete,
        int $rowsCount,
        array $expectedLimits,
        bool $isTableSwapped
    ): void {
        $ruleCollection = $this->createStub(Collection::class);
        $ruleCollection->method('addFieldToFilter')->willReturnSelf();
        $ruleCollection->method('getItems')->willReturn([]);
        $this->collectionFactory->method('create')->willReturn($ruleCollection);
        $this->resource->method('getTableName')->willReturnArgument(0);

        $limits = [];
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $select->method('limit')->willReturnCallback(
            function (int $count, ?int $offset = null) use (&$limits, $select): Select {
                $limits[] = [$count, (int)$offset];
                return $select;
            }
        );
        $connection = $this->resource->getConnection();
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturnCallback(
            function () use (&$limits, $rowsToDelete, $rowsCount): string|false {
                if (!$limits) {
                    return (string)$rowsToDelete;
                }
                return end($limits)[1] < $rowsCount ? '1' : false;
            }
        );
        $connection->method('createTableByDdl')->willReturn($this->createStub(Table::class));
        $connection->expects($isTableSwapped ? $this->once() : $this->never())->method('renameTablesBatch');

        $indexer = $this->createStub(IndexerInterface::class);
        $indexer->method('isScheduled')->willReturn(true);
        $this->indexerRegistry->method('get')->willReturn($indexer);

        $this->builder->reindexByIds([11, 22]);

        $this->assertSame($expectedLimits, $limits);
    }

    /**
     * @return array
     */
    public static function cleanupStrategyDataProvider(): array
    {
        return [
            'nothing to delete' => [0, 40, [], false],
            'exactly 25%' => [10, 40, [[1, 39]], false],
            'more than 25%' => [10, 39, [[1, 39], [1, 0]], true],
            'more than 25%, but 25.00% after rounding' => [2501, 10003, [[1, 10001]], false],
            '25.01% after rounding' => [5001, 20000, [[1, 20000], [1, 0]], true],
            'table emptied in the meantime' => [10, 0, [[1, 39], [1, 0]], false],
        ];
    }
}
