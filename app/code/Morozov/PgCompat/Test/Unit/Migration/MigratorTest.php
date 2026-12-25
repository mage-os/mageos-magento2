<?php

declare(strict_types=1);

// phpcs:disable Magento2.Commenting.ClassPropertyPHPDocFormatting -- the rule does not know combined types
// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\Migration;

use Morozov\PgCompat\Migration\CoreSchema;
use Morozov\PgCompat\Migration\Migrator;
use Morozov\PgCompat\Migration\MysqlSource;
use Morozov\PgCompat\Migration\PostgresTarget;
use Morozov\PgCompat\Migration\Progress;
use Morozov\PgCompat\Migration\SkippedTables;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class MigratorTest extends TestCase
{
    /**
     * @var MysqlSource&MockObject
     */
    private MysqlSource&MockObject $source;

    /**
     * @var PostgresTarget&MockObject
     */
    private PostgresTarget&MockObject $target;

    /**
     * @var Migrator
     */
    private Migrator $migrator;

    protected function setUp(): void
    {
        $this->source = $this->createMock(MysqlSource::class);
        $this->source->method('tables')->willReturn([
            'acme_label' => ['next_id' => 3, 'rows' => 5],
            'cron_schedule' => ['next_id' => 9, 'rows' => 7],
            'sales_order' => ['next_id' => 8, 'rows' => 1],
        ]);
        $this->source->method('columns')->willReturnMap([
            ['acme_label', ['id' => 'int']],
            ['sales_order', ['entity_id' => 'int', 'acme_code' => 'varchar']],
        ]);
        $this->source->method('totals')->willReturn(['2', '3']);

        $this->target = $this->createMock(PostgresTarget::class);
        $this->target->method('tables')->willReturn(['cron_schedule', 'indexer_state', 'sales_order']);
        $this->target->method('columns')->willReturnMap([
            ['acme_label', ['id' => ['integer', false]]],
            ['sales_order', ['entity_id' => ['integer', false]]],
        ]);
        $this->target->method('attempt')->willReturnCallback(static fn (callable $step) => $step());
        $this->target->method('restore')->willReturn([]);

        $coreSchema = $this->createMock(CoreSchema::class);
        $coreSchema->method('hasTable')->willReturnCallback(
            static fn (string $table) => !str_starts_with($table, 'acme')
        );
        $coreSchema->method('hasColumn')->willReturnCallback(
            static fn (string $table, string $column) => !str_starts_with($column, 'acme')
        );
        $this->migrator = new Migrator($this->source, $this->target, $coreSchema, new SkippedTables());
    }

    public function testPlanNamesWhatIsNewAndWhatIsLeftOut(): void
    {
        $this->target->expects(self::never())->method('begin');

        $plan = $this->migrator->plan();

        self::assertSame(
            ['core' => false, 'create' => true, 'add' => [], 'next_id' => 3, 'rows' => 5],
            $plan->copy['acme_label']
        );
        self::assertSame(
            ['core' => true, 'create' => false, 'add' => ['acme_code'], 'next_id' => 8, 'rows' => 1],
            $plan->copy['sales_order']
        );
        self::assertSame(['cron_schedule'], array_keys($plan->skip));
    }

    public function testEverythingIsCopiedAndCompared(): void
    {
        $this->target->method('totals')->willReturn(['2', '3']);
        $this->target->method('copy')->willReturn(2);
        $this->target->expects(self::once())->method('prepare')->with(['acme_label', 'sales_order', 'cron_schedule']);
        $this->target->expects(self::exactly(2))->method('continueIds');
        $this->target->expects(self::once())->method('commit');
        $this->target->expects(self::never())->method('rollBack');

        self::assertSame(['rows' => 4, 'tables' => 2, 'warnings' => []], $this->migrate());
    }

    public function testProgressCountsEveryRowAndCorrectsTheEstimate(): void
    {
        $this->source->method('read')->willReturnCallback(static fn () => yield from [['1'], ['2']]);
        $this->target->method('totals')->willReturn(['2', '3']);
        $this->target->method('copy')->willReturnCallback(
            static fn (string $table, array $columns, iterable $rows) => count(iterator_to_array($rows, false))
        );
        $advanced = 0;
        $resized = [];
        $steps = [];
        $progress = $this->createMock(Progress::class);
        $progress->method('advance')->willReturnCallback(static function (int $units) use (&$advanced): void {
            $advanced += $units;
        });
        $progress->method('resize')->willReturnCallback(static function (int $units) use (&$resized): void {
            $resized[] = $units;
        });
        $progress->method('step')->willReturnCallback(static function (string $title, int $units = 0) use (&$steps): void {
            $steps[$title] = $units;
        });

        $this->migrate($progress);

        self::assertSame(4, $advanced);
        self::assertSame([-3, 1], $resized);
        self::assertSame(6, $steps['Copying 2 tables']);
    }

    public function testErrorInAnotherModuleIsOnlyReported(): void
    {
        $this->target->method('totals')->willReturn(['2', '3']);
        $this->target->method('createTable')->willThrowException(new \RuntimeException('no such type'));
        $this->target->method('copy')->willReturn(2);
        $this->target->expects(self::once())->method('commit');

        self::assertSame(
            ['rows' => 2, 'tables' => 1, 'warnings' => ['acme_label was not created: no such type']],
            $this->migrate()
        );
    }

    public function testDifferenceInACoreTableUndoesEverything(): void
    {
        $this->target->method('totals')->willReturnCallback(
            static fn (string $table) => $table === 'sales_order' ? ['1', '3'] : ['2', '3']
        );
        $this->expectUndo('sales_order was not copied: The copy differs. number of rows: 2 in MySQL, 1 in Postgres');

        $this->migrate();
    }

    public function testNewOrderDuringTheCopyUndoesEverything(): void
    {
        $this->target->method('totals')->willReturn(['2', '3']);
        $this->source->method('hasNewActivity')->willReturn(true);
        $this->expectUndo('maintenance mode');

        $this->migrate();
    }

    private function expectUndo(string $message): void
    {
        $this->target->expects(self::never())->method('commit');
        $this->target->expects(self::never())->method('continueIds');
        $this->target->expects(self::once())->method('rollBack');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($message);
    }

    private function migrate(?Progress $progress = null): array
    {
        return $this->migrator->run($this->migrator->plan(), $progress ?? $this->createMock(Progress::class));
    }
}
