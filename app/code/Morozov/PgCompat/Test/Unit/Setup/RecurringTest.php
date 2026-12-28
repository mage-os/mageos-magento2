<?php
declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\Setup;

use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\Setup\ModuleContextInterface;
use Magento\Framework\Setup\SchemaSetupInterface;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;
use Morozov\PgCompat\DB\Dialect\TableTuning;
use Morozov\PgCompat\Setup\Recurring;
use PHPUnit\Framework\TestCase;

class RecurringTest extends TestCase
{
    public function testIndexesAndCleaningAreSetUpOnPostgres(): void
    {
        $pdo = $this->createMock(\PDO::class);
        $adapter = $this->createMock(Postgres::class);
        $adapter->method('getConnection')->willReturn($pdo);
        $tuning = $this->createMock(TableTuning::class);
        $tuning->expects($this->once())->method('apply')->with($pdo);

        (new Recurring($tuning))->install(
            $this->schemaSetup($adapter),
            $this->createMock(ModuleContextInterface::class)
        );
    }

    public function testMysqlIsLeftAlone(): void
    {
        $tuning = $this->createMock(TableTuning::class);
        $tuning->expects($this->never())->method('apply');

        (new Recurring($tuning))->install(
            $this->schemaSetup($this->createMock(Mysql::class)),
            $this->createMock(ModuleContextInterface::class)
        );
    }

    private function schemaSetup(object $adapter): SchemaSetupInterface
    {
        $setup = $this->createMock(SchemaSetupInterface::class);
        $setup->method('getConnection')->willReturn($adapter);
        return $setup;
    }
}
