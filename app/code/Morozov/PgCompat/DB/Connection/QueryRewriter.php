<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line
// phpcs:disable Magento2.SQL.RawQuery -- the SQL itself is the purpose of this class

namespace Morozov\PgCompat\DB\Connection;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Morozov\PgCompat\DB\Dialect\MysqlSyntax;
use Morozov\PgCompat\DB\Dialect\OnUpdateTimestamp;
use Morozov\PgCompat\DB\Dialect\UpsertBuilder;

/**
 * Remaining query-text translations that still need a live connection:
 * SHOW TABLES/TRIGGERS/CREATE (catalog lookup), ON DUPLICATE KEY fallback
 * (known sites use insertOnDuplicate/insertFromSelect; raw text still rewritten).
 * SHOW VARIABLES is patched at the three Magento call sites, not rewritten here.
 * Empty *_id = '' from Select::where() is coerced in quoteInto()/prepareSqlCondition().
 */
class QueryRewriter
{
    /**
     * Drops the tables one by one: a single DROP SCHEMA locks all of them and can run out of lock memory.
     */
    public const CLEAR_DATABASE = <<<'SQL'
        DO $$
        DECLARE
            name text;
        BEGIN
            FOR name IN SELECT tablename FROM pg_tables WHERE schemaname = 'public' LOOP
                EXECUTE format('DROP TABLE IF EXISTS public.%I CASCADE', name);
                COMMIT;
            END LOOP;
            DROP SCHEMA IF EXISTS public CASCADE;
        END $$
        SQL;

    /** The insert, its table and columns, and what to update */
    private const ON_DUPLICATE_KEY = '/^(\s*INSERT\s+INTO\s+["`]?(\w+)["`]?\s*(?:\((?!\s*SELECT\b)([^)]+)\))?.*)'
        . '\s+ON\s+DUPLICATE\s+KEY\s+UPDATE\s+(.+?)[;\s]*$/is';

    /** One "column = expression" up to a comma outside of brackets and quotes */
    private const ASSIGNMENT = '/\G\s*(?:["`]?\w+["`]?\.)?["`]?(\w+)["`]?\s*='
        . '((?:\'(?:[^\']|\'\')*\'|(\((?:[^()\']++|\'(?:[^\']|\'\')*\'|(?3))*+\))|[^,()\'])+)(?:,|$)/';

    /**
     * @param UpsertBuilder $upsertBuilder
     * @param MysqlSyntax $mysqlSyntax
     */
    public function __construct(
        private readonly UpsertBuilder $upsertBuilder,
        private readonly MysqlSyntax $mysqlSyntax
    ) {
    }

    /**
     * Translate a MySQL statement
     *
     * @param string $sql
     * @param AdapterInterface $adapter
     * @return string
     */
    public function rewrite(string $sql, AdapterInterface $adapter): string
    {
        if (preg_match('/^\s*INSERT\s+IGNORE\s+INTO\b/i', $sql)) {
            $sql = preg_replace('/^\s*INSERT\s+IGNORE\b/i', 'INSERT', rtrim($sql, "; \n"));
            return $this->mysqlSyntax->toPostgres($sql) . UpsertBuilder::IGNORE;
        }
        if (preg_match('/^\s*EXPLAIN\s+(SELECT\b.*)$/is', $sql, $m) && !str_contains($sql, '?')) {
            return 'SELECT * FROM pgcompat_explain(' . $adapter->quote($this->rewrite($m[1], $adapter)) . ')';
        }
        if (preg_match('/^\s*SET\s.*\bUNIQUE_CHECKS\s*=/i', $sql)) {
            // Postgres always enforces uniqueness; there is nothing to switch off around schema setup.
            return 'SELECT 1';
        }
        // VACUUM cannot run inside a transaction and Postgres does it by itself; the statistics are worth updating now.
        if (preg_match('/^\s*(?:OPTIMIZE|ANALYZE)\s+TABLE\s+(["`]?)(\w+)\1[;\s]*$/i', $sql, $m)) {
            return 'ANALYZE ' . $adapter->quoteIdentifier($m[2]);
        }
        // setup:uninstall recreates the database, which Postgres does not allow for the one the session uses.
        if (preg_match('/^\s*DROP\s+DATABASE\s+IF\s+EXISTS\b/i', $sql)) {
            return self::CLEAR_DATABASE;
        }
        if (preg_match('/^\s*CREATE\s+DATABASE\s+IF\s+NOT\s+EXISTS\b/i', $sql)) {
            return 'CREATE SCHEMA IF NOT EXISTS public';
        }
        $sql = $this->rewriteMysqlShow($sql, $adapter);
        return $this->mysqlSyntax->toPostgres($this->rewriteOnDuplicateKey($sql, $adapter));
    }

    /**
     * Translate the SHOW statements and the list of triggers
     *
     * Triggers that stand in for ON UPDATE CURRENT_TIMESTAMP are not listed: in MySQL they are a column
     * attribute, and core would otherwise treat them as leftover Mview triggers.
     *
     * @param string $sql
     * @param AdapterInterface $adapter
     * @return string
     */
    private function rewriteMysqlShow(string $sql, AdapterInterface $adapter): string
    {
        if (preg_match('/^\s*SHOW TABLES\s*$/i', $sql)) {
            return "SELECT tablename FROM pg_tables WHERE schemaname = 'public'";
        }
        if (preg_match("/^\s*SHOW TABLE STATUS LIKE ['\"]([^'\"]+)['\"]/i", $sql, $m)) {
            return 'SELECT tablename AS "Name", \'innodb\' AS "Engine", \'utf8mb4_general_ci\' AS "Collation"'
                . ' FROM pg_tables WHERE schemaname = \'public\' AND tablename LIKE ' . $adapter->quote($m[1]);
        }
        if (preg_match("/SHOW TABLES LIKE ['\"]([^'\"]+)['\"]/i", $sql, $m)) {
            return 'SELECT tablename FROM pg_tables WHERE schemaname = \'public\' AND tablename LIKE '
                . $adapter->quote($m[1]);
        }
        // Core compares this with DEFINER below. A Postgres trigger always runs with the rights of the current user.
        if (preg_match('/^\s*SELECT\s+CURRENT_USER\(\)[;\s]*$/i', $sql)) {
            return 'SELECT CURRENT_USER';
        }
        if (preg_match('/FROM\s+"information_schema"\."TRIGGERS"/i', $sql)) {
            return 'SELECT t.tgname AS "TRIGGER_NAME",
                    COALESCE(obj_description(p.oid, \'pg_proc\'), p.prosrc) AS "ACTION_STATEMENT",
                    c.relname AS "EVENT_OBJECT_TABLE", CURRENT_USER AS "DEFINER"
                FROM pg_trigger t
                JOIN pg_class c ON c.oid = t.tgrelid
                JOIN pg_namespace n ON n.oid = c.relnamespace
                JOIN pg_proc p ON p.oid = t.tgfoid
                WHERE NOT t.tgisinternal AND n.nspname = \'public\'
                    AND p.proname <> ' . $adapter->quote(OnUpdateTimestamp::FUNCTION_NAME);
        }
        if (preg_match("/^\s*SHOW TRIGGERS(?:\s+LIKE ['\"]([^'\"]+)['\"])?[;\s]*$/i", $sql, $m)) {
            return 'SELECT t.tgname AS "Trigger", c.relname AS "Table"
                FROM pg_trigger t JOIN pg_class c ON c.oid = t.tgrelid JOIN pg_proc p ON p.oid = t.tgfoid
                WHERE NOT t.tgisinternal AND c.relname LIKE ' . $adapter->quote($m[1] ?? '%') . '
                    AND p.proname <> ' . $adapter->quote(OnUpdateTimestamp::FUNCTION_NAME);
        }
        if (preg_match('/SHOW CREATE TABLE\s+(\S+)/i', $sql, $m)) {
            $table = trim($m[1], ';"\'`');
            return 'SELECT ' . $adapter->quote($table) . ' AS "Table", '
                . $adapter->quote('CREATE TABLE ' . $table) . ' AS "Create Table"';
        }
        if (preg_match('/SHOW CREATE TRIGGER\s+(\S+)/i', $sql, $m)) {
            return 'SELECT pg_get_triggerdef(t.oid) AS "SQL Original Statement"
                FROM pg_trigger t WHERE NOT t.tgisinternal AND t.tgname = ' . $adapter->quote(trim($m[1], ';"\'`'));
        }
        if (preg_match('/^\s*DROP TRIGGER IF EXISTS\s+("?[A-Za-z0-9_]+"?)\s*$/i', $sql, $m)) {
            $name = trim($m[1], '"');
            $table = $adapter->fetchOne(
                'SELECT c.relname FROM pg_trigger t JOIN pg_class c ON c.oid = t.tgrelid
                 WHERE t.tgname = ' . $adapter->quote($name) . ' AND NOT t.tgisinternal'
            );
            if ($table) {
                return sprintf(
                    'DROP TRIGGER IF EXISTS %s ON %s',
                    $adapter->quoteIdentifier($name),
                    $adapter->quoteIdentifier($table)
                );
            }
            return 'SELECT 1';
        }
        return $sql;
    }

    /**
     * Translate ON DUPLICATE KEY UPDATE
     *
     * @param string $sql
     * @param AdapterInterface $adapter
     * @return string
     */
    private function rewriteOnDuplicateKey(string $sql, AdapterInterface $adapter): string
    {
        if (stripos($sql, 'DUPLICATE') === false) {
            return $sql;
        }
        if (!preg_match(self::ON_DUPLICATE_KEY, $sql, $m)) {
            return $sql;
        }
        [, $insert, $table, $cols, $assignments] = $m;
        $columns = array_keys($adapter->describeTable($table));
        $cols = $cols === '' ? $columns : array_map(static fn (string $col) => trim($col, " \t\r\n\"'`"), explode(',', $cols));
        $conflict = $this->upsertBuilder->conflictTarget($adapter, $table, $cols);
        if (!$conflict) {
            return $insert;
        }
        $expressions = [];
        $offset = 0;
        while ($offset < strlen($assignments)) {
            if (!preg_match(self::ASSIGNMENT, $assignments, $part, 0, $offset)) {
                return $sql;
            }
            $expressions[$part[1]] = $this->upsertBuilder->updateExpression(trim($part[2]), $table, $columns);
            $offset += strlen($part[0]);
        }
        return $insert . $this->upsertBuilder->onConflictClause($conflict, [], $expressions);
    }
}
