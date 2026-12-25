<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Compat\Setup;

use Magento\Framework\App\ResourceConnection;
use Magento\Setup\Model\FixtureGenerator\SqlCollector;
use Morozov\PgCompat\DB\EngineResolver;

/**
 * The generator of test data saves one product, reads the inserts from the profiler and repeats them with other values.
 * Core finds the inserts by MySQL backticks, so on Postgres it found none and created nothing.
 */
class ReadCollectedInserts
{
    private const INSERT = '/^\s*INSERT\s+INTO\s+(?:"?\w+"?\.)?"?(?<table>\w+)"?\s*\((?<fields>[^)]*)\)\s*'
        . 'VALUES\s*\((?<rows>.*?)\)\s*(?:ON\s+CONFLICT\b.*|RETURNING\b.*)?$/is';

    /** @var array<int, array{0: array[], 1: string}> */
    private array $inserts = [];

    /**
     * @param EngineResolver $engineResolver
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(
        private readonly EngineResolver $engineResolver,
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    /**
     * Read the inserts that the profiler collected
     *
     * @param SqlCollector $subject
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterDisable(SqlCollector $subject): void
    {
        $this->inserts = [];
        if (!$this->engineResolver->isPostgres()) {
            return;
        }
        $connection = $this->resourceConnection->getConnection();
        $inserts = [];
        // The profiler also records the queries of describeTable(), so all inserts are read first.
        foreach ($connection->getProfiler()->getQueryProfiles() ?: [] as $profile) {
            $inserts[] = $this->read($profile->getQuery(), array_values($profile->getQueryParams()));
        }
        foreach (array_filter($inserts) as [$rows, $table]) {
            $id = $this->idColumn($connection->describeTable($table));
            // The adapter leaves an empty id out of the insert; the generator expects to see it.
            $this->inserts[] = [
                array_map(static fn (array $row) => $row && $id !== null ? $row + [$id => null] : $row, $rows),
                $table,
            ];
        }
    }

    /**
     * Return the inserts that were read
     *
     * @param SqlCollector $subject
     * @param array $result
     * @return array
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterGetSql(SqlCollector $subject, array $result): array
    {
        return $this->engineResolver->isPostgres() ? $this->inserts : $result;
    }

    /**
     * Get the name of the identity column
     *
     * @param array $columns
     * @return string|null
     */
    private function idColumn(array $columns): ?string
    {
        foreach ($columns as $name => $column) {
            if (!empty($column['IDENTITY'])) {
                return $name;
            }
        }
        return null;
    }

    /**
     * Split an insert into its rows and table
     *
     * @param string $sql
     * @param array $bind
     * @return array{0: array[], 1: string}|null Rows by column name, and the table
     */
    private function read(string $sql, array $bind): ?array
    {
        // A new number of a sequence table
        if (preg_match('/^\s*INSERT\s+INTO\s+(?:"?\w+"?\.)?"?(\w+)"?\s+DEFAULT\s+VALUES\b/i', $sql, $m)) {
            return [[[]], $m[1]];
        }
        if (!preg_match(self::INSERT, $sql, $m)) {
            return null;
        }
        $fields = array_map(static fn ($field) => trim($field, " \t\n\""), explode(',', $m['fields']));
        $rows = [];
        foreach (preg_split('/\)\s*,\s*\(/', $m['rows']) as $row) {
            $values = [];
            foreach (explode(',', $row) as $value) {
                $value = trim($value);
                $values[] = match (strtoupper($value)) {
                    '?' => array_shift($bind),
                    'NULL', 'DEFAULT' => null,
                    default => trim($value, "'"),
                };
            }
            if (count($values) !== count($fields)) {
                return null;
            }
            $rows[] = array_combine($fields, $values);
        }
        return [$rows, $m['table']];
    }
}
