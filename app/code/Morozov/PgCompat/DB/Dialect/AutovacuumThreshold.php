<?php

declare(strict_types=1);

// phpcs:disable Magento2.SQL.RawQuery -- the SQL itself is the purpose of this class

namespace Morozov\PgCompat\DB\Dialect;

/**
 * Makes Postgres clean a table when 2 % of its rows are old versions, not 20 %.
 *
 * An update in Postgres leaves the old version of the row in the table until autovacuum removes it, and by default
 * it waits for a fifth of the table. Magento updates the same rows again and again (import, mass update, indexers),
 * so the attribute tables stayed at 15 to 20 % of old versions: loading 100 products took 35 ms instead of 18 ms,
 * an export of 5000 products 730 ms instead of 610 ms. MySQL removes old versions all the time.
 *
 * It is a setting of the table, so it also works where the settings of the server cannot be changed.
 */
class AutovacuumThreshold
{
    public const SETTINGS = 'autovacuum_vacuum_scale_factor = 0.02, autovacuum_vacuum_insert_scale_factor = 0.02,'
        . ' autovacuum_analyze_scale_factor = 0.05';

    /**
     * Tables that are kept after a restart and have no autovacuum setting of their own.
     */
    private const WITHOUT = <<<'SQL'
        SELECT c.oid::regclass::text
        FROM pg_class c
        WHERE c.relnamespace = 'public'::regnamespace AND c.relkind = 'r' AND c.relpersistence = 'p'
            AND c.relname = COALESCE(?, c.relname)
            AND NOT EXISTS (SELECT 1 FROM unnest(c.reloptions) AS o (setting) WHERE o.setting LIKE 'autovacuum%')
        ORDER BY c.relname
        SQL;

    /**
     * Reading and writing the tables goes on while this runs.
     *
     * @param \PDO $connection
     * @param string|null $table One table, or null for all tables
     * @return int Number of tables that got the setting
     */
    public function lower(\PDO $connection, ?string $table = null): int
    {
        $statement = $connection->prepare(self::WITHOUT);
        $statement->execute([$table]);
        $tables = $statement->fetchAll(\PDO::FETCH_COLUMN);
        if ($tables) {
            // One statement for Postgres, so either all tables get the setting or none.
            $connection->exec(implode('; ', array_map(
                static fn (string $table): string => sprintf('ALTER TABLE %s SET (%s)', $table, self::SETTINGS),
                $tables
            )));
        }
        return count($tables);
    }
}
