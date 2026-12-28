<?php

declare(strict_types=1);

// phpcs:disable Magento2.SQL.RawQuery -- the SQL itself is the purpose of this class

namespace Morozov\PgCompat\DB\Logger;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Logger\QueryAnalyzerException;
use Magento\Framework\DB\Logger\QueryAnalyzerInterface;
use Magento\Framework\DB\Logger\QueryIndexAnalyzer;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;

/**
 * The index check of Magento's query log (dev:query-log:enable --include-index-check=true) for Postgres.
 *
 * Core reads the columns that EXPLAIN has on MySQL. Here the plan of Postgres is read, and added to the log when it
 * shows a problem. The statement itself is not run again.
 */
class QueryPlanAnalyzer implements QueryAnalyzerInterface
{
    private const SMALL_TABLE = 100;

    /**
     * @param ResourceConnection $resource
     * @param QueryIndexAnalyzer $mysqlAnalyzer
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly QueryIndexAnalyzer $mysqlAnalyzer
    ) {
    }

    /**
     * @inheritDoc
     */
    public function process(string $sql, array $bindings): array
    {
        $adapter = $this->resource->getConnection();
        if (!$adapter instanceof Postgres) {
            return $this->mysqlAnalyzer->process($sql, $bindings);
        }
        if (!preg_match('/^[\s(]*(SELECT|INSERT|UPDATE|DELETE|WITH)\b/i', $sql)) {
            throw new QueryAnalyzerException("Can't process query type");
        }

        $connection = $adapter->getConnection();
        $savepoint = $connection->inTransaction();
        try {
            // Straight to the driver: the adapter would write this to the same log.
            if ($savepoint) {
                $connection->exec('SAVEPOINT pgcompat_plan');
            }
            $statement = $connection->prepare('EXPLAIN (FORMAT JSON) ' . $sql);
            $statement->execute($bindings);
            $plan = json_decode((string) $statement->fetchColumn(), true)[0]['Plan'] ?? [];
            $rows = $this->tableRows($connection);
        } catch (\Throwable) {
            if ($savepoint) {
                $connection->exec('ROLLBACK TO SAVEPOINT pgcompat_plan');
            }
            throw new QueryAnalyzerException('No plan available');
        }
        if ($savepoint) {
            $connection->exec('RELEASE SAVEPOINT pgcompat_plan');
        }
        return $this->issues($plan, $rows);
    }

    /**
     * What is suspicious in a plan, followed by the plan itself.
     *
     * @param array $plan The top node of EXPLAIN (FORMAT JSON)
     * @param int[] $rows Number of rows by table
     * @return string[]
     */
    public function issues(array $plan, array $rows): array
    {
        $issues = [];
        $lines = [];
        $hashed = json_encode($plan);
        $visit = function (array $node, int $depth) use (&$visit, &$issues, &$lines, $rows, $hashed): void {
            $type = $node['Node Type'] ?? '';
            $table = $node['Relation Name'] ?? '';
            if ($type === 'Seq Scan' && ($rows[$table] ?? 0) >= self::SMALL_TABLE) {
                $issues[] = sprintf('%s %s (%d rows)', self::FULL_TABLE_SCAN, $table, $rows[$table]);
            }
            if (str_ends_with($type, 'Sort')) {
                $issues[] = self::FILESORT;
            }
            if (($node['Parent Relationship'] ?? '') === 'SubPlan'
                && !str_contains($hashed, 'hashed ' . ($node['Subplan Name'] ?? ''))
            ) {
                $issues[] = self::DEPENDENT_SUBQUERY;
            }
            $lines[] = str_repeat('  ', $depth) . $this->describe($node);
            foreach ($node['Plans'] ?? [] as $child) {
                $visit($child, $depth + 1);
            }
        };
        $visit($plan, 1);
        if ($issues) {
            $issues = array_values(array_unique($issues));
            $issues[count($issues) - 1] .= "\nPLAN:\n" . implode("\n", $lines);
        }
        return $issues;
    }

    /**
     * Describe a step of a query plan
     *
     * @param array $node
     * @return string
     */
    private function describe(array $node): string
    {
        $text = $node['Node Type'] ?? '';
        if (isset($node['Index Name'])) {
            $text .= ' using ' . $node['Index Name'];
        }
        if (isset($node['Relation Name'])) {
            $text .= ' on ' . $node['Relation Name'];
        }
        $text .= sprintf(' (cost %.0f, rows %d)', $node['Total Cost'] ?? 0, $node['Plan Rows'] ?? 0);
        foreach (['Index Cond', 'Hash Cond', 'Merge Cond', 'Join Filter', 'Filter', 'Sort Key'] as $key) {
            if (isset($node[$key])) {
                $text .= ' ' . $key . ': ' . mb_strimwidth(implode(', ', (array) $node[$key]), 0, 200, '...');
            }
        }
        return $text;
    }

    /**
     * Get the estimated number of rows of the larger tables
     *
     * @param \PDO $connection
     * @return array<string, int>
     */
    private function tableRows(\PDO $connection): array
    {
        return array_map('intval', $connection->query(
            "SELECT relname, reltuples::bigint FROM pg_class"
            . " WHERE relkind = 'r' AND reltuples >= " . self::SMALL_TABLE . ' AND pg_table_is_visible(oid)'
        )->fetchAll(\PDO::FETCH_KEY_PAIR));
    }
}
