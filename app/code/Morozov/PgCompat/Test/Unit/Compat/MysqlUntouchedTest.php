<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\Compat;

use Magento\Catalog\Model\ResourceModel\Product\Indexer\Price\IndexTableStructure;
use Magento\CatalogInventory\Api\StockConfigurationInterface;
use Magento\CatalogInventory\Model\Indexer\ProductPriceIndexFilter;
use Magento\CatalogInventory\Model\ResourceModel\Indexer\Stock\StatusExpression\DefaultExpression;
use Magento\CatalogInventory\Model\ResourceModel\Stock\Item;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\ResourceConnection\ConnectionAdapterInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\DdlCache;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Query\Generator;
use Magento\Framework\DB\Select;
use Magento\Framework\ObjectManagerInterface;
use Magento\SalesRule\Model\ResourceModel\Rule;
use Morozov\PgCompat\Compat\AsynchronousOperations\Model\BulkStatus\CalculatedStatusSql;
use Morozov\PgCompat\Compat\CatalogInventory\GroupBySafeDefaultExpression;
use Morozov\PgCompat\Compat\CatalogInventory\GroupBySafeProductPriceIndexFilter;
use Morozov\PgCompat\Compat\CatalogInventory\GroupBySafeStockStatusQueryProcessor;
use Morozov\PgCompat\Compat\SalesRule\ActiveAttributesGroupByPlugin;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres as PostgresAdapter;
use Morozov\PgCompat\DB\ConnectionFactory;
use Morozov\PgCompat\DB\EngineResolver;
use Morozov\PgCompat\DB\Postgres;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * With the module installed on a MySQL store, Magento's own code has to run.
 */
class MysqlUntouchedTest extends TestCase
{
    #[DataProvider('connections')]
    public function testConnectionFactory(string $engine, string $created, string $adapterClass): void
    {
        $adapter = $this->createMock($adapterClass);
        $adapter->expects($this->once())->method('setCacheAdapter');
        $connection = $this->createStub(ConnectionAdapterInterface::class);
        $connection->method('getConnection')->willReturn($adapter);
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->once())->method('create')->with($created)->willReturn($connection);
        $objectManager->method('get')->willReturn($this->createStub(DdlCache::class));

        $this->assertSame($adapter, (new ConnectionFactory($objectManager))->create(['engine' => $engine]));
    }

    public static function connections(): array
    {
        return [
            'the adapter configured in the store' => ['innodb', ConnectionAdapterInterface::class, Mysql::class],
            'postgres' => ['postgresql', Postgres::class, PostgresAdapter::class],
        ];
    }

    public function testQueriesStayAsMagentoWritesThem(): void
    {
        $mysql = $this->createStub(AdapterInterface::class);
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($mysql);

        $select = $this->createMock(Select::class);
        $select->expects($this->never())->method('setPart');
        (new GroupBySafeStockStatusQueryProcessor($resource))->processQuery($select);

        $expression = new \Zend_Db_Expr('original');
        $original = $this->createStub(DefaultExpression::class);
        $original->method('getExpression')->willReturn($expression);
        $this->assertSame(
            $expression,
            (new GroupBySafeDefaultExpression($this->createStub(ScopeConfigInterface::class), $original))
                ->getExpression($mysql, true)
        );

        $filter = $this->createMock(ProductPriceIndexFilter::class);
        $filter->expects($this->once())->method('modifyPrice');
        (new GroupBySafeProductPriceIndexFilter(
            $this->createStub(StockConfigurationInterface::class),
            $this->createStub(Item::class),
            $filter,
            $resource,
            'indexer',
            $this->createStub(Generator::class)
        ))->modifyPrice($this->createStub(IndexTableStructure::class));

        $rule = $this->createStub(Rule::class);
        $rule->method('getConnection')->willReturn($mysql);
        $this->assertSame(
            ['original'],
            (new ActiveAttributesGroupByPlugin())->aroundGetActiveAttributes($rule, static fn () => ['original'])
        );

        $status = new CalculatedStatusSql(new EngineResolver($this->config('innodb')));
        $this->assertStringContainsString('(IF(', (string) $status->get('operation'));
    }

    private function config(string $engine): DeploymentConfig
    {
        $config = $this->createStub(DeploymentConfig::class);
        $config->method('get')->willReturn(['engine' => $engine]);
        $config->method('isDbAvailable')->willReturn(true);
        return $config;
    }
}
