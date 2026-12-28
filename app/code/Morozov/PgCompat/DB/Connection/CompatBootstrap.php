<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line
// phpcs:disable Magento2.SQL.RawQuery -- the SQL itself is the purpose of this class

namespace Morozov\PgCompat\DB\Connection;

use Morozov\PgCompat\DB\Dialect\CaseInsensitiveColumns;
use Morozov\PgCompat\DB\Dialect\TextSearchIndex;

/**
 * Creates the MySQL functions core SQL uses and converts columns that MySQL compares without regard to case.
 *
 * TODO: move this to setup:install and setup:upgrade, so that web requests never change the schema.
 */
class CompatBootstrap
{
    private const LOCK_ID = 7203115;

    private const EXTENSIONS = ['citext', TextSearchIndex::EXTENSION];

    private const FUNCTIONS = [
        'round(double precision, integer) RETURNS numeric' => 'SELECT ROUND($1::numeric, $2)',
        'round(real, integer) RETURNS numeric' => 'SELECT ROUND($1::numeric, $2)',
        '"if"(boolean, anycompatible, anycompatible) RETURNS anycompatible' => 'SELECT CASE WHEN $1 THEN $2 ELSE $3 END',
        '"if"(numeric, anycompatible, anycompatible) RETURNS anycompatible' =>
            'SELECT CASE WHEN $1 <> 0 THEN $2 ELSE $3 END',
        'ifnull(anycompatible, anycompatible) RETURNS anycompatible' => 'SELECT COALESCE($1, $2)',
        'find_in_set(text, text) RETURNS integer' =>
            "SELECT CASE WHEN $1 IS NULL OR $2 IS NULL THEN NULL"
            . " ELSE COALESCE(array_position(string_to_array($2, ','), $1), 0) END",
        'timediff(timestamptz, timestamptz) RETURNS interval' => 'SELECT $1 - $2',
        'time_to_sec(interval) RETURNS numeric' => 'SELECT TRUNC(EXTRACT(EPOCH FROM $1))',
        'find_in_set(bigint, text) RETURNS integer' => 'SELECT find_in_set($1::text, $2)',
    ];

    /**
     * Like in MySQL, a lock belongs to the connection: it can be taken several times and is released on disconnect.
     */
    private const VOLATILE_FUNCTIONS = [
        'get_lock(name text, timeout integer) RETURNS integer LANGUAGE plpgsql' => <<<'SQL'
            DECLARE
                lock_key bigint := hashtextextended(name, 0);
                previous text := current_setting('lock_timeout');
                result integer := 1;
            BEGIN
                IF pg_try_advisory_lock(lock_key) THEN
                    RETURN 1;
                ELSIF timeout <= 0 THEN
                    RETURN 0;
                END IF;
                PERFORM set_config('lock_timeout', LEAST(timeout, 604800) || 's', true);
                BEGIN
                    PERFORM pg_advisory_lock(lock_key);
                EXCEPTION WHEN lock_not_available THEN
                    result := 0;
                END;
                PERFORM set_config('lock_timeout', previous, true);
                RETURN result;
            END
            SQL,
        'release_lock(name text) RETURNS integer LANGUAGE sql' =>
            'SELECT pg_advisory_unlock(hashtextextended(name, 0))::integer',
        'is_used_lock(name text) RETURNS integer LANGUAGE sql' =>
            "SELECT pid FROM pg_locks WHERE locktype = 'advisory' AND granted AND objsubid = 1"
            . ' AND database = (SELECT oid FROM pg_database WHERE datname = current_database())'
            . ' AND (classid::bigint << 32 | objid::bigint) = hashtextextended(name, 0) LIMIT 1',
        // EXPLAIN with the column that core reads from the answer of MySQL.
        'pgcompat_explain(query text) RETURNS TABLE(id integer, "rows" bigint, "Extra" text) LANGUAGE plpgsql' => <<<'SQL'
            BEGIN
                id := 0;
                FOR "Extra" IN EXECUTE 'EXPLAIN ' || query LOOP
                    "rows" := substring("Extra" from ' rows=(\d+)');
                    IF "rows" IS NOT NULL THEN
                        id := id + 1;
                        RETURN NEXT;
                    END IF;
                END LOOP;
            END
            SQL,
        'unix_timestamp() RETURNS bigint LANGUAGE sql' =>
            'SELECT floor(extract(epoch FROM statement_timestamp()))::bigint',
        'unix_timestamp(at timestamp) RETURNS bigint LANGUAGE sql' => 'SELECT floor(extract(epoch FROM at))::bigint',
    ];

    private const INSTALLED_VERSION = "obj_description(to_regprocedure('public.utc_timestamp()'), 'pg_proc')";

    /**
     * @var bool
     */
    private bool $ready = false;

    /**
     * Check whether the database is known to be prepared
     *
     * @return bool
     */
    public function isReady(): bool
    {
        return $this->ready;
    }

    /**
     * Check the database again before the next use
     *
     * @return void
     */
    public function markDirty(): void
    {
        $this->ready = false;
    }

    /**
     * Create the missing extensions and functions and convert the remaining columns
     *
     * @param \PDO $connection
     * @param callable $onColumnConverted Called with the name of each table that was changed
     * @return void
     * @throws \RuntimeException When the database user may not create functions or extensions
     */
    public function ensure(\PDO $connection, callable $onColumnConverted): void
    {
        if ($this->ready) {
            return;
        }
        try {
            // One statement, because every request starts with it.
            [$installed, $hasPendingColumns] = $connection->query(
                'SELECT ' . self::INSTALLED_VERSION . ', ' . CaseInsensitiveColumns::anyPendingExpression()
            )->fetch(\PDO::FETCH_NUM);
            if ((string) $installed !== $this->version()) {
                $this->locked($connection, fn () => $this->createFunctions($connection));
            }
            if ((int) $hasPendingColumns === 1) {
                $this->locked($connection, fn () => $this->convertColumns($connection, $onColumnConverted));
            }
        } catch (\PDOException $e) {
            throw new \RuntimeException(
                'Cannot prepare the Postgres database for Magento. The database user has to be allowed to create'
                    . ' functions and the extensions ' . implode(', ', self::EXTENSIONS) . ': ' . $e->getMessage(),
                0,
                $e
            );
        }
        $this->ready = true;
    }

    /**
     * Get the version of the functions of this module
     *
     * @return string
     */
    private function version(): string
    {
        return hash('sha256', json_encode([self::EXTENSIONS, self::FUNCTIONS, self::VOLATILE_FUNCTIONS]));
    }

    /**
     * Get the version of the functions in the database
     *
     * @param \PDO $connection
     * @return string
     */
    private function installedVersion(\PDO $connection): string
    {
        return (string) $connection->query('SELECT ' . self::INSTALLED_VERSION)->fetchColumn();
    }

    /**
     * Create the functions that MySQL has and Postgres has not
     *
     * @param \PDO $connection
     * @return void
     */
    private function createFunctions(\PDO $connection): void
    {
        if ($this->installedVersion($connection) === $this->version()) {
            return;
        }
        // An interrupted uninstall can leave the database without any schema.
        if ($connection->query('SELECT current_schema()')->fetchColumn() === null) {
            $connection->exec('CREATE SCHEMA IF NOT EXISTS public');
        }
        foreach (self::EXTENSIONS as $extension) {
            $connection->exec('CREATE EXTENSION IF NOT EXISTS ' . $extension);
        }
        foreach (self::FUNCTIONS as $signature => $body) {
            $connection->exec(
                "CREATE OR REPLACE FUNCTION $signature LANGUAGE sql IMMUTABLE PARALLEL SAFE AS \$\$ $body \$\$"
            );
        }
        foreach (self::VOLATILE_FUNCTIONS as $signature => $body) {
            $connection->exec("CREATE OR REPLACE FUNCTION $signature VOLATILE AS \$\$ $body \$\$");
        }
        // Created last: its comment marks the whole set as complete.
        $connection->exec(
            'CREATE OR REPLACE FUNCTION utc_timestamp() RETURNS timestamp LANGUAGE sql STABLE PARALLEL SAFE AS'
                . " \$\$ SELECT date_trunc('second', statement_timestamp() AT TIME ZONE 'UTC') \$\$"
        );
        $connection->exec("COMMENT ON FUNCTION utc_timestamp() IS '" . $this->version() . "'");
    }

    /**
     * Get the text columns that still compare case-sensitively
     *
     * @param \PDO $connection
     * @return array
     */
    private function pendingColumns(\PDO $connection): array
    {
        return $connection->query(CaseInsensitiveColumns::pendingQuery())->fetchAll(\PDO::FETCH_NUM);
    }

    /**
     * Convert text columns to a case-insensitive type
     *
     * @param \PDO $connection
     * @param callable $onColumnConverted
     * @return void
     */
    private function convertColumns(\PDO $connection, callable $onColumnConverted): void
    {
        foreach ($this->pendingColumns($connection) as [$table, $column, $type]) {
            foreach (CaseInsensitiveColumns::convertStatements($table, $column, $type) as $sql) {
                $connection->exec($sql);
            }
            $onColumnConverted($table);
        }
    }

    /**
     * Two processes creating the same function at once fail with "tuple concurrently updated".
     *
     * @param \PDO $connection
     * @param callable $action
     * @return void
     */
    private function locked(\PDO $connection, callable $action): void
    {
        $connection->exec('SELECT pg_advisory_lock(' . self::LOCK_ID . ')');
        try {
            $action();
        } finally {
            $connection->exec('SELECT pg_advisory_unlock(' . self::LOCK_ID . ')');
        }
    }
}
