<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line

namespace Morozov\PgCompat\Migration;

/**
 * Copies the rows of an old MySQL store to a new one that Magento has installed on Postgres.
 */
class Migrator
{
    private const ROWS_BETWEEN_REPORTS = 500;

    /**
     * @param MysqlSource $source
     * @param PostgresTarget $target
     * @param CoreSchema $coreSchema
     * @param SkippedTables $skippedTables
     */
    public function __construct(
        private readonly MysqlSource $source,
        private readonly PostgresTarget $target,
        private readonly CoreSchema $coreSchema,
        private readonly SkippedTables $skippedTables
    ) {
    }

    /**
     * Only reads both databases.
     *
     * @param string[] $skip
     * @return Plan
     */
    public function plan(array $skip = []): Plan
    {
        $plan = new Plan();
        $sourceTables = $this->source->tables();
        $targetTables = array_flip($this->target->tables());
        foreach ($sourceTables as $table => ['next_id' => $nextId, 'rows' => $rows]) {
            $reason = $this->skippedTables->reason($table, $skip);
            if ($reason !== null) {
                $plan->skip[$table] = $reason;
                continue;
            }
            $isNew = !isset($targetTables[$table]);
            $old = $this->source->columns($table);
            $new = $isNew ? [] : $this->target->columns($table);
            $plan->copy[$table] = [
                'core' => $this->coreSchema->hasTable($table),
                'create' => $isNew,
                'add' => $isNew ? [] : array_keys(array_diff_key($old, $new)),
                'next_id' => $nextId,
                'rows' => $rows,
            ];
            $missing = array_filter(
                array_keys(array_diff_key($new, $old)),
                fn ($column) => $this->coreSchema->hasColumn($table, $column)
            );
            if ($missing) {
                $plan->notices[] = "$table: the old store has no " . implode(', ', $missing);
            }
        }
        foreach (array_keys(array_diff_key($targetTables, $sourceTables)) as $table) {
            if ($this->coreSchema->hasTable($table) && $this->skippedTables->reason($table) === null) {
                $plan->notices[] = "$table: there is no such table in the old store";
            }
        }
        return $plan;
    }

    /**
     * Copy the tables and return the warnings
     *
     * @param Plan $plan
     * @param Progress $progress
     * @return array{rows: int, tables: int, warnings: string[]}
     */
    public function run(Plan $plan, Progress $progress): array
    {
        $warnings = [];
        $progress->step('Preparing the new store');
        $this->target->begin();
        try {
            $tables = $this->createMissing($plan, $warnings);
            $existing = array_flip($this->target->tables());
            $cleared = array_diff(array_keys(array_intersect_key($plan->skip, $existing)), SkippedTables::KEPT);
            $this->target->prepare([...array_keys($tables), ...$cleared]);

            $estimates = array_map(static fn (array $table) => $table['rows'], array_intersect_key($plan->copy, $tables));
            $progress->step('Copying ' . count($tables) . ' tables', array_sum($estimates), 'rows');
            $rows = 0;
            foreach ($tables as $table => $isCore) {
                try {
                    $count = $this->target->attempt(fn () => $this->copyTable($table, $progress));
                } catch (\Throwable $e) {
                    $this->reportOrThrow($isCore, "$table was not copied", $e, $warnings);
                    unset($tables[$table]);
                    continue;
                }
                $rows += $count;
                $progress->resize($count - $estimates[$table]);
            }

            foreach ($this->target->restore($progress) as $foreignKey) {
                $warnings[] = "Some rows refer to rows that do not exist, as in the old store. $foreignKey";
            }
            $progress->step('Checking that the old store has no new orders');
            if ($this->source->hasNewActivity()) {
                throw new \RuntimeException(
                    'Orders, carts or customers were saved in the old store during the copy. Turn on its maintenance mode.'
                );
            }
            $progress->step('Saving and collecting statistics');
            $this->target->requireReindex();
            // Postgres does not undo changes of sequences, so this waits until the checks have passed.
            foreach (array_keys($tables) as $table) {
                $this->target->continueIds($table, $plan->copy[$table]['next_id']);
            }
            $this->target->keepSearchSettings();
            $this->target->commit();
        } catch (\Throwable $e) {
            $this->target->rollBack();
            throw $e;
        }
        return ['rows' => $rows, 'tables' => count($tables), 'warnings' => $warnings];
    }

    /**
     * Create the tables and columns that the new store does not have
     *
     * @param Plan $plan
     * @param array $warnings
     * @return array<string, bool> Whether the table is a part of Magento, by name
     */
    private function createMissing(Plan $plan, array &$warnings): array
    {
        $failed = $this->createTables(array_keys(array_filter($plan->copy, static fn (array $table) => $table['create'])));
        $tables = [];
        foreach ($plan->copy as $table => ['core' => $isCore, 'add' => $columns]) {
            if (isset($failed[$table])) {
                $this->reportOrThrow($isCore, "$table was not created", $failed[$table], $warnings);
                continue;
            }
            foreach ($columns as $column) {
                try {
                    $this->target->attempt(fn () => $this->target->addColumn($this->source, $table, $column));
                } catch (\Throwable $e) {
                    $isCoreColumn = $this->coreSchema->hasColumn($table, $column);
                    $this->reportOrThrow($isCoreColumn, "$table.$column was not added", $e, $warnings);
                }
            }
            $tables[$table] = $isCore;
        }
        return $tables;
    }

    /**
     * A table can refer to one that is created later, so the failed ones are tried again while others succeed.
     *
     * @param string[] $tables
     * @return array<string, \Throwable> Errors by table
     */
    private function createTables(array $tables): array
    {
        do {
            $failed = [];
            foreach ($tables as $table) {
                try {
                    $this->target->attempt(fn () => $this->target->createTable($this->source, $table));
                } catch (\Throwable $e) {
                    $failed[$table] = $e;
                }
            }
            $isProgress = count($failed) < count($tables);
            $tables = array_keys($failed);
        } while ($failed && $isProgress);
        return $failed;
    }

    /**
     * Copy one table
     *
     * @param string $table
     * @param Progress $progress
     * @return int
     */
    private function copyTable(string $table, Progress $progress): int
    {
        $progress->item($table);
        $source = $this->source->columns($table);
        $columns = array_intersect_key($this->target->columns($table), $source);
        $source = array_replace($columns, array_intersect_key($source, $columns));
        $count = $this->target->copy(
            $table,
            array_keys($columns),
            $this->counted($this->source->read($table, $source), $progress),
            new RowEncoder($columns)
        );
        $differences = Totals::differences(
            $this->source->totals($table, $columns),
            $this->target->totals($table, $columns),
            array_keys($columns)
        );
        if ($differences) {
            throw new \RuntimeException('The copy differs. ' . implode('; ', $differences));
        }
        return $count;
    }

    /**
     * Report the progress while the rows are read
     *
     * @param iterable $rows
     * @param Progress $progress
     * @return \Generator
     */
    private function counted(iterable $rows, Progress $progress): \Generator
    {
        $count = 0;
        foreach ($rows as $row) {
            yield $row;
            if (++$count === self::ROWS_BETWEEN_REPORTS) {
                $progress->advance($count);
                $count = 0;
            }
        }
        $progress->advance($count);
    }

    /**
     * Stop at an error in a core table, otherwise add a warning
     *
     * @param bool $isCore
     * @param string $message
     * @param \Throwable $e
     * @param array $warnings
     * @return void
     */
    private function reportOrThrow(bool $isCore, string $message, \Throwable $e, array &$warnings): void
    {
        $message .= ': ' . strtok($e->getMessage(), "\n");
        if ($isCore) {
            throw new \RuntimeException($message, 0, $e);
        }
        $warnings[] = $message;
    }
}
