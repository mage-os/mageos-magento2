<?php
declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Dialect;

use Morozov\PgCompat\DB\Dialect\AutovacuumThreshold;
use Morozov\PgCompat\DB\Dialect\IndexOrder;
use Morozov\PgCompat\DB\Dialect\TableTuning;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TableTuningTest extends TestCase
{
    #[DataProvider('tables')]
    public function testIndexesAndCleaningAreSetUpForTheSameTables(?string $table): void
    {
        $pdo = $this->createMock(\PDO::class);
        $order = $this->createMock(IndexOrder::class);
        $order->expects($this->once())->method('align')->with($pdo, $table);
        $threshold = $this->createMock(AutovacuumThreshold::class);
        $threshold->expects($this->once())->method('lower')->with($pdo, $table);

        (new TableTuning($order, $threshold))->apply($pdo, $table);
    }

    public static function tables(): array
    {
        return ['all tables' => [null], 'one table' => ['customer_grid_flat']];
    }
}
