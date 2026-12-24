<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Setup\Declaration\Schema\Db\MySQL\DDL\Triggers;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Ddl\Table as DdlTable;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Setup\Declaration\Schema\Dto\Column;
use Magento\Framework\Setup\Declaration\Schema\Dto\Table;
use Magento\Framework\Setup\Declaration\Schema\ElementHistory;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Renaming a table with onCreate="migrateDataFromAnotherTable(...)" copies each value into the column with its name.
 */
#[DbIsolation(false)]
class MigrateDataFromAnotherTableTest extends TestCase
{
    private const OLD_TABLE = 'test_migrate_data_item';
    private const NEW_TABLE = 'test_migrate_data_entry';

    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var AdapterInterface
     */
    private $connection;

    protected function setUp(): void
    {
        $this->resourceConnection = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $this->connection = $this->resourceConnection->getConnection();
        $this->dropTables();
    }

    protected function tearDown(): void
    {
        $this->dropTables();
    }

    public function testCopiesValuesIntoTheColumnsWithTheSameName(): void
    {
        // A column added by a later setup:upgrade ends up last in the table, wherever it is declared.
        // Names match case-insensitively, like in MySQL.
        $this->createTable(self::OLD_TABLE, ['sku', 'Title', 'description', 'color']);
        $this->connection->insertMultiple(
            $this->resourceConnection->getTableName(self::OLD_TABLE),
            [
                ['sku' => 'SKU-1', 'Title' => 'Blue shirt', 'description' => 'Cotton', 'color' => 'blue'],
                ['sku' => 'SKU-2', 'Title' => 'Red cap', 'description' => 'One size', 'color' => 'red'],
            ]
        );
        $columns = ['sku', 'color', 'title', 'description'];
        $this->createTable(self::NEW_TABLE, $columns);

        $this->migrate($columns);

        $this->assertSame(
            [
                ['item_id' => '1', 'sku' => 'SKU-1', 'color' => 'blue', 'title' => 'Blue shirt',
                    'description' => 'Cotton'],
                ['item_id' => '2', 'sku' => 'SKU-2', 'color' => 'red', 'title' => 'Red cap',
                    'description' => 'One size'],
            ],
            $this->fetchNewTable()
        );
    }

    public function testLeavesColumnsOnlyTheNewTableHasAtTheirDefault(): void
    {
        $this->createTable(self::OLD_TABLE, ['sku']);
        $this->connection->insert($this->resourceConnection->getTableName(self::OLD_TABLE), ['sku' => 'SKU-1']);
        $columns = ['created_by', 'sku'];
        $this->createTable(self::NEW_TABLE, $columns);

        $this->migrate($columns);

        $this->assertSame([['item_id' => '1', 'created_by' => null, 'sku' => 'SKU-1']], $this->fetchNewTable());
    }

    public function testStopsWhenTheNewTableLacksAColumnOfTheOldOne(): void
    {
        // Renamed columns can't be matched; copying the others would lose their values when the old table is dropped.
        // The new table is dropped again, so that the next run retries the migration instead of dropping the old table.
        $this->createTable(self::OLD_TABLE, ['sku', 'name', 'legacy_code']);
        $this->connection->insert(
            $this->resourceConnection->getTableName(self::OLD_TABLE),
            ['sku' => 'SKU-1', 'name' => 'Blue shirt', 'legacy_code' => 'A1']
        );
        $columns = ['sku', 'title'];
        $this->createTable(self::NEW_TABLE, $columns);

        try {
            $this->migrate($columns);
            $this->fail('The migration should stop when values would be lost.');
        } catch (LocalizedException $exception) {
            $this->assertSame(
                sprintf(
                    'Can\'t migrate the data of table "%1$s" to table "%2$s" because "%2$s" has no column named '
                    . '"name", "legacy_code". Columns are copied by name, so rename or remove columns in a separate '
                    . 'release.',
                    $this->resourceConnection->getTableName(self::OLD_TABLE),
                    $this->resourceConnection->getTableName(self::NEW_TABLE)
                ),
                $exception->getMessage()
            );
        }
        $this->assertFalse(
            $this->connection->isTableExists($this->resourceConnection->getTableName(self::NEW_TABLE))
        );
        $this->assertSame(
            [['item_id' => '1', 'sku' => 'SKU-1', 'name' => 'Blue shirt', 'legacy_code' => 'A1']],
            $this->connection->fetchAll(
                $this->connection->select()->from($this->resourceConnection->getTableName(self::OLD_TABLE))
            )
        );
    }

    public function testOnlyLogsWhenTheOldTableDoesNotExist(): void
    {
        // For example, when the module is installed after the table was renamed. The log line reveals a misspelled
        // table name.
        $columns = ['sku'];
        $this->createTable(self::NEW_TABLE, $columns);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('notice')
            ->with(
                sprintf(
                    'No data was migrated to table "%s" because table "%s" doesn\'t exist in resource "default".',
                    $this->resourceConnection->getTableName(self::NEW_TABLE),
                    $this->resourceConnection->getTableName(self::OLD_TABLE)
                )
            );

        $this->migrate($columns, $logger);

        $this->assertSame([], $this->fetchNewTable());
    }

    /**
     * Run the trigger of a new table whose columns are declared in the given order
     *
     * @param string[] $columnNames
     * @param LoggerInterface|null $logger
     * @return void
     */
    private function migrate(array $columnNames, ?LoggerInterface $logger = null): void
    {
        $table = new Table(
            $this->resourceConnection->getTableName(self::NEW_TABLE),
            'table',
            self::NEW_TABLE,
            'default',
            'innodb',
            'utf8mb4',
            'utf8mb4_general_ci',
            'migrateDataFromAnotherTable(' . self::OLD_TABLE . ')'
        );
        $columns = [];
        foreach (array_merge(['item_id'], $columnNames) as $name) {
            $columns[$name] = new Column($name, 'varchar', $table);
        }
        $table->addColumns($columns);

        $trigger = Bootstrap::getObjectManager()->create(
            MigrateDataFromAnotherTable::class,
            $logger ? ['logger' => $logger] : []
        );
        $this->assertTrue($trigger->isApplicable($table->getOnCreate()));
        $trigger->getCallback(new ElementHistory($table))();
    }

    /**
     * Create a table with an item_id primary key followed by nullable text columns in the given order
     *
     * @param string $name
     * @param string[] $columnNames
     * @return void
     */
    private function createTable(string $name, array $columnNames): void
    {
        $table = $this->connection->newTable($this->resourceConnection->getTableName($name));
        $table->addColumn(
            'item_id',
            DdlTable::TYPE_INTEGER,
            null,
            ['identity' => true, 'unsigned' => true, 'nullable' => false, 'primary' => true]
        );
        foreach ($columnNames as $columnName) {
            $table->addColumn($columnName, DdlTable::TYPE_TEXT, 255);
        }
        $this->connection->createTable($table);
    }

    /**
     * @return array[]
     */
    private function fetchNewTable(): array
    {
        $select = $this->connection->select()
            ->from($this->resourceConnection->getTableName(self::NEW_TABLE))
            ->order('item_id');

        return $this->connection->fetchAll($select);
    }

    /**
     * @return void
     */
    private function dropTables(): void
    {
        foreach ([self::OLD_TABLE, self::NEW_TABLE] as $name) {
            $this->connection->dropTable($this->resourceConnection->getTableName($name));
        }
    }
}
