<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Setup\Test\Unit\Declaration\Schema\Db\MySQL\DDL\Triggers;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\DDL\Triggers\MigrateDataFromAnotherTable;
use Magento\Framework\Setup\Declaration\Schema\Dto\Column;
use Magento\Framework\Setup\Declaration\Schema\Dto\Table;
use Magento\Framework\Setup\Declaration\Schema\ElementHistory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Error handling of the trigger. The copy itself is covered by the integration test of the same name.
 */
class MigrateDataFromAnotherTableTest extends TestCase
{
    /**
     * @var AdapterInterface|MockObject
     */
    private $adapter;

    /**
     * @var MigrateDataFromAnotherTable
     */
    private $trigger;

    protected function setUp(): void
    {
        $this->adapter = $this->createMock(AdapterInterface::class);
        $this->adapter->method('isTableExists')->with('item')->willReturn(true);
        $this->adapter->method('describeTable')->with('item')->willReturn(['sku' => []]);
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $this->adapter->method('select')->willReturn($select);
        $this->adapter->method('insertFromSelect')->willReturn('INSERT INTO entry SELECT sku FROM item');

        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getTableName')->willReturnArgument(0);
        $resourceConnection->method('getConnection')->with('default')->willReturn($this->adapter);

        $this->trigger = new MigrateDataFromAnotherTable(
            $resourceConnection,
            $this->createStub(LoggerInterface::class)
        );
    }

    public function testDropsTheNewTableAndRethrowsWhenTheCopyFailsWithAnError(): void
    {
        $error = new \Error('Copy failed');
        $this->adapter->method('query')->willThrowException($error);
        $this->adapter->expects($this->once())->method('dropTable')->with('entry');

        try {
            $this->migrate();
            $this->fail('The error of the copy should be rethrown.');
        } catch (\Error $exception) {
            $this->assertSame($error, $exception);
        }
    }

    public function testNamesBothErrorsWhenTheNewTableCanNotBeDropped(): void
    {
        // Left in place, the new table would make the next run skip the migration and drop the old table.
        $copyException = new \RuntimeException('Copy failed');
        $this->adapter->method('query')->willThrowException($copyException);
        $this->adapter->method('dropTable')->willThrowException(new \RuntimeException('Drop failed'));

        try {
            $this->migrate();
            $this->fail('The migration should fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'The data of table "item" couldn\'t be migrated to table "entry", and table "entry" couldn\'t be '
                . 'dropped afterwards. Drop table "entry" before you run setup:upgrade again, or table "item" is '
                . 'dropped with its data.' . PHP_EOL . 'Migration error: Copy failed' . PHP_EOL
                . 'Drop error: Drop failed',
                $exception->getMessage()
            );
            $this->assertSame($copyException, $exception->getPrevious());
        }
    }

    /**
     * Run the trigger of table "entry", which is renamed from table "item"
     *
     * @return void
     */
    private function migrate(): void
    {
        $table = new Table(
            'entry',
            'table',
            'entry',
            'default',
            'innodb',
            'utf8mb4',
            'utf8mb4_general_ci',
            'migrateDataFromAnotherTable(item)'
        );
        $table->addColumns(['sku' => new Column('sku', 'varchar', $table)]);

        $this->trigger->getCallback(new ElementHistory($table))();
    }
}
