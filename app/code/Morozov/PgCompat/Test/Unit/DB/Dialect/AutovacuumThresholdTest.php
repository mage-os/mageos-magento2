<?php
declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Dialect;

use Morozov\PgCompat\DB\Dialect\AutovacuumThreshold;
use PHPUnit\Framework\TestCase;

class AutovacuumThresholdTest extends TestCase
{
    public function testEveryTableWithoutASettingGetsItInOneStatement(): void
    {
        $executed = [];
        $connection = $this->connection(['catalog_product_entity_int', '"Some"'], $executed);

        $this->assertSame(2, (new AutovacuumThreshold())->lower($connection));
        $this->assertSame(
            [
                'ALTER TABLE catalog_product_entity_int SET (' . AutovacuumThreshold::SETTINGS . ');'
                . ' ALTER TABLE "Some" SET (' . AutovacuumThreshold::SETTINGS . ')',
            ],
            $executed
        );
    }

    public function testNothingIsDoneWhenEveryTableHasASetting(): void
    {
        $executed = [];
        $this->assertSame(0, (new AutovacuumThreshold())->lower($this->connection([], $executed)));
        $this->assertSame([], $executed);
    }

    public function testOneTableCanBeAskedFor(): void
    {
        $executed = [];
        $connection = $this->connection(['customer_grid_flat'], $executed, 'customer_grid_flat');

        $this->assertSame(1, (new AutovacuumThreshold())->lower($connection, 'customer_grid_flat'));
        $this->assertSame(['ALTER TABLE customer_grid_flat SET (' . AutovacuumThreshold::SETTINGS . ')'], $executed);
    }

    private function connection(array $tables, array &$executed, ?string $table = null): \PDO
    {
        $statement = $this->createMock(\PDOStatement::class);
        $statement->expects($this->once())->method('execute')->with([$table])->willReturn(true);
        $statement->method('fetchAll')->willReturn($tables);
        $connection = $this->createMock(\PDO::class);
        $connection->method('prepare')->with($this->stringContains('c.relname = COALESCE(?, c.relname)'))
            ->willReturn($statement);
        $connection->method('exec')->willReturnCallback(function (string $sql) use (&$executed): int {
            $executed[] = $sql;
            return 0;
        });
        return $connection;
    }
}
