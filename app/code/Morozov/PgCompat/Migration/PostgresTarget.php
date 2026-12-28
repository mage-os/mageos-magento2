<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line
// phpcs:disable Magento2.SQL.RawQuery -- the SQL itself is the purpose of this class

namespace Morozov\PgCompat\Migration;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Morozov\PgCompat\DB\Adapter\PostgresAdapterInterface;
use Morozov\PgCompat\DB\Dialect\PgIdentifier;

/**
 * The new store. Everything happens in one transaction: after an error the database is as it was.
 */
class PostgresTarget
{
    private const BATCH_ROWS = 5000;

    private const BATCH_BYTES = 8388608;

    /** @var array<int, array{table: string, name: string, definition: string}> */
    private array $foreignKeys = [];

    /** @var string[] */
    private array $indexes = [];

    /** @var string[] */
    private array $withoutTriggers = [];

    /** Address and index prefix of the search engine */
    private const SEARCH_SETTINGS = "scope = 'default' AND path ~ '^catalog/search/(engine|(opensearch|elasticsearch\d*)_.+)$'";

    /**
     * @var array
     */
    private array $searchSettings = [];

    /**
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(private readonly ResourceConnection $resourceConnection)
    {
    }

    /**
     * Check whether the store uses Postgres
     *
     * @return bool
     */
    public function isPostgres(): bool
    {
        return $this->adapter() instanceof PostgresAdapterInterface;
    }

    /**
     * Get the name of the database
     *
     * @return string
     */
    public function database(): string
    {
        return (string) $this->value('SELECT current_database()');
    }

    /**
     * Get the tables
     *
     * @return string[] Names without the prefix
     */
    public function tables(): array
    {
        $prefix = $this->resourceConnection->getTablePrefix();
        $names = $this->rows("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY 1");
        $tables = [];
        foreach (array_column($names, 0) as $name) {
            if ($prefix === '' || str_starts_with($name, $prefix)) {
                $tables[] = substr($name, strlen($prefix));
            }
        }
        return $tables;
    }

    /**
     * Get the column types of a table
     *
     * @param string $table
     * @return array<string, array{0: string, 1: bool}> Type and whether NULL is allowed, by column
     */
    public function columns(string $table): array
    {
        $columns = [];
        $rows = $this->rows(
            'SELECT attname, format_type(atttypid, NULL), (NOT attnotnull)::int FROM pg_attribute WHERE attnum > 0'
            . ' AND NOT attisdropped AND attrelid = to_regclass(' . $this->quote($this->relation($table)) . ') ORDER BY attnum'
        );
        foreach ($rows as [$name, $type, $nullable]) {
            $columns[$name] = [$type, (bool) $nullable];
        }
        return $columns;
    }

    /**
     * Check whether a table has rows
     *
     * @param string $table
     * @return bool
     */
    public function hasRows(string $table): bool
    {
        return (bool) $this->value('SELECT EXISTS (SELECT 1 FROM ' . $this->relation($table) . ')::int');
    }

    /**
     * For example "Postgres 18 magento".
     *
     * @return string
     */
    public function title(): string
    {
        return 'Postgres ' . (int) $this->value('SHOW server_version') . ' ' . $this->database();
    }

    /**
     * Start the transaction
     *
     * @return void
     */
    public function begin(): void
    {
        $this->pdo()->exec('BEGIN');
    }

    /**
     * Finish the transaction
     *
     * @return void
     */
    public function commit(): void
    {
        $this->pdo()->exec('COMMIT');
        $this->adapter()->resetDdlCache();
    }

    /**
     * Undo the transaction
     *
     * @return void
     */
    public function rollBack(): void
    {
        $this->pdo()->exec('ROLLBACK');
        $this->adapter()->resetDdlCache();
    }

    /**
     * Undoes only this step after an error.
     *
     * @param callable $step
     * @return mixed
     */
    public function attempt(callable $step): mixed
    {
        $this->pdo()->exec('SAVEPOINT migration_step');
        try {
            $result = $step();
        } catch (\Throwable $e) {
            $this->pdo()->exec('ROLLBACK TO SAVEPOINT migration_step');
            throw $e;
        }
        $this->pdo()->exec('RELEASE SAVEPOINT migration_step');
        return $result;
    }

    /**
     * Create a table of the old store
     *
     * @param MysqlSource $source
     * @param string $table
     * @return void
     */
    public function createTable(MysqlSource $source, string $table): void
    {
        $this->adapter()->createTable($source->definition($table, $this->resourceConnection->getTableName($table)));
    }

    /**
     * Add a column of the old store
     *
     * @param MysqlSource $source
     * @param string $table
     * @param string $column
     * @return void
     */
    public function addColumn(MysqlSource $source, string $table, string $column): void
    {
        $this->adapter()->addColumn(
            $this->resourceConnection->getTableName($table),
            $column,
            $source->columnDefinition($table, $column)
        );
    }

    /**
     * Remove indexes, foreign keys and triggers before the copy
     *
     * Rows arrive in any order, so foreign keys are created again after the copy. The same for indexes, which are
     * faster to build at once. Triggers would write every row to the lists of changes.
     *
     * @param string[] $tables
     * @return void
     */
    public function prepare(array $tables): void
    {
        $rows = $this->rows(
            // A key that an earlier copy left without a check is checked again
            "SELECT conrelid::regclass::text, conname, replace(pg_get_constraintdef(oid), ' NOT VALID', '')"
            . " FROM pg_constraint WHERE contype = 'f' AND connamespace = 'public'::regnamespace ORDER BY 1, 2"
        );
        foreach ($rows as [$table, $name, $definition]) {
            $this->foreignKeys[] = ['table' => $table, 'name' => $name, 'definition' => $definition];
            $this->pdo()->exec("ALTER TABLE $table DROP CONSTRAINT " . PgIdentifier::quote($name));
        }
        foreach ($tables as $table) {
            $indexes = $this->rows(
                "SELECT indexrelid::regclass::text, pg_get_indexdef(indexrelid), obj_description(indexrelid, 'pg_class')"
                . ' FROM pg_index'
                . ' WHERE NOT indisunique AND indrelid = to_regclass(' . $this->quote($this->relation($table)) . ')'
            );
            foreach ($indexes as [$name, $definition, $comment]) {
                // The comment names the columns that the module added to an index of a list table.
                $this->indexes[$name] = $definition
                    . ($comment === null ? '' : "; COMMENT ON INDEX $name IS " . $this->quote($comment));
                $this->pdo()->exec('DROP INDEX ' . $name);
            }
            $this->pdo()->exec('ALTER TABLE ' . $this->relation($table) . ' DISABLE TRIGGER USER');
            $this->withoutTriggers[] = $table;
        }
        $this->searchSettings = $this->rows(
            'SELECT path, value FROM ' . $this->relation('core_config_data') . ' WHERE ' . self::SEARCH_SETTINGS
        );
        if ($tables) {
            $this->pdo()->exec('TRUNCATE ' . implode(', ', array_map([$this, 'relation'], $tables)));
        }
    }

    /**
     * Build the indexes and foreign keys again
     *
     * @param Progress $progress
     * @return array<int, string> Foreign keys that some old rows break; only new rows are checked by them
     */
    public function restore(Progress $progress): array
    {
        $progress->step('Building indexes', count($this->indexes), 'indexes');
        foreach ($this->indexes as $name => $definition) {
            $progress->item(trim($name, '"'));
            $this->pdo()->exec($definition);
            $progress->advance(1);
        }
        $progress->step('Checking links between tables', count($this->foreignKeys), 'links');
        $broken = [];
        foreach ($this->foreignKeys as ['table' => $table, 'name' => $name, 'definition' => $definition]) {
            $progress->item($table);
            $sql = "ALTER TABLE $table ADD CONSTRAINT " . PgIdentifier::quote($name) . ' ' . $definition;
            try {
                $this->attempt(fn () => $this->pdo()->exec($sql));
            } catch (\PDOException $e) {
                if ($e->getCode() !== '23503') {
                    throw $e;
                }
                $this->pdo()->exec($sql . ' NOT VALID');
                $broken[] = $table . ': ' . $definition;
            }
            $progress->advance(1);
        }
        foreach ($this->withoutTriggers as $table) {
            $this->pdo()->exec('ALTER TABLE ' . $this->relation($table) . ' ENABLE TRIGGER USER');
        }
        return $broken;
    }

    /**
     * Copy rows into a table
     *
     * @param string $table
     * @param string[] $columns
     * @param iterable $rows
     * @param RowEncoder $encoder
     * @return int
     */
    public function copy(string $table, array $columns, iterable $rows, RowEncoder $encoder): int
    {
        $relation = $this->relation($table);
        $fields = implode(', ', array_map([PgIdentifier::class, 'quote'], $columns));
        $count = 0;
        $size = 0;
        $lines = [];
        $send = function () use (&$lines, &$size, $relation, $fields): void {
            if ($lines && !$this->pdo()->pgsqlCopyFromArray($relation, $lines, "\t", '\\\\N', $fields)) {
                throw new \RuntimeException($this->pdo()->errorInfo()[2] ?? 'COPY failed');
            }
            $lines = [];
            $size = 0;
        };
        foreach ($rows as $row) {
            $line = $encoder->encode($row);
            $lines[] = $line;
            $size += strlen($line);
            $count++;
            if (count($lines) >= self::BATCH_ROWS || $size >= self::BATCH_BYTES) {
                $send();
            }
        }
        $send();
        return $count;
    }

    /**
     * Get the totals that both databases have to agree on
     *
     * @param string $table
     * @param array[] $columns Postgres type and whether NULL is allowed, by column
     * @return array<int, ?string> Number of rows and one total for each column
     */
    public function totals(string $table, array $columns): array
    {
        $totals = ['COUNT(*)'];
        foreach ($columns as $name => [$type]) {
            $column = PgIdentifier::quote($name);
            $totals[] = match (Totals::kind($type)) {
                Totals::SUM => "SUM($column::numeric)",
                Totals::TEXT => "SUM(char_length($column::text))",
                Totals::BYTES => "SUM(octet_length($column))",
                default => "COUNT($column)",
            };
        }
        return array_map(
            static fn ($value) => $value === null ? null : (string) $value,
            $this->rows('SELECT ' . implode(', ', $totals) . ' FROM ' . $this->relation($table))[0]
        );
    }

    /**
     * New rows continue the numbers of the old store, also after rows that were deleted there.
     *
     * @param string $table
     * @param int|null $nextId
     * @return void
     */
    public function continueIds(string $table, ?int $nextId): void
    {
        $columns = $this->rows(
            'SELECT attname FROM pg_attribute WHERE attidentity <> \'\' AND attrelid = to_regclass('
            . $this->quote($this->relation($table)) . ')'
        );
        foreach ($columns as [$column]) {
            $this->pdo()->query(sprintf(
                'SELECT setval(pg_get_serial_sequence(%s, %s), GREATEST(%d, COALESCE((SELECT MAX(%s) FROM %s), 0) + 1), false)',
                $this->quote($this->relation($table)),
                $this->quote($column),
                max(1, (int) $nextId),
                PgIdentifier::quote($column),
                $this->relation($table)
            ));
        }
    }

    /**
     * With the settings of the old store both would write to the same search index.
     *
     * @return void
     */
    public function keepSearchSettings(): void
    {
        if (!$this->searchSettings) {
            return;
        }
        $table = $this->relation('core_config_data');
        $this->pdo()->exec("DELETE FROM $table WHERE " . self::SEARCH_SETTINGS);
        $insert = $this->pdo()->prepare("INSERT INTO $table (scope, scope_id, path, value) VALUES ('default', 0, ?, ?)");
        foreach ($this->searchSettings as $setting) {
            $insert->execute($setting);
        }
    }

    /**
     * The indexes have to be built from the new rows.
     *
     * @return void
     */
    public function requireReindex(): void
    {
        $this->pdo()->exec('UPDATE ' . $this->relation('indexer_state') . " SET status = 'invalid'");
        $this->pdo()->exec('ANALYZE');
    }

    /**
     * Get the quoted name of a table
     *
     * @param string $table
     * @return string
     */
    private function relation(string $table): string
    {
        return 'public.' . PgIdentifier::quote($this->resourceConnection->getTableName($table));
    }

    /**
     * Read one value
     *
     * @param string $sql
     * @return mixed
     */
    private function value(string $sql): mixed
    {
        return $this->pdo()->query($sql)->fetchColumn();
    }

    /**
     * Read all rows of a query
     *
     * @param string $sql
     * @return array
     */
    private function rows(string $sql): array
    {
        return $this->pdo()->query($sql)->fetchAll(\PDO::FETCH_NUM);
    }

    /**
     * Quote a value
     *
     * @param string $value
     * @return string
     */
    private function quote(string $value): string
    {
        return $this->pdo()->quote($value);
    }

    /**
     * Get the adapter
     *
     * @return AdapterInterface
     */
    private function adapter(): AdapterInterface
    {
        return $this->resourceConnection->getConnection();
    }

    /**
     * Get the PDO connection
     *
     * @return \PDO
     */
    private function pdo(): \PDO
    {
        return $this->adapter()->getConnection();
    }
}
