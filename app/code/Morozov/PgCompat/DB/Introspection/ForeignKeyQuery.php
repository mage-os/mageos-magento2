<?php

declare(strict_types=1);

// phpcs:disable Magento2.Functions.StaticFunction -- functions without state

namespace Morozov\PgCompat\DB\Introspection;

/**
 * Foreign keys of one table, read from pg_constraint. The same query on information_schema takes about fifty times
 * longer, and the schema comparison runs it for every table.
 */
class ForeignKeyQuery
{
    /**
     * Get the query for the foreign keys of a table
     *
     * @param string $quotedTable
     * @param string $quotedSchema
     * @return string
     */
    public static function sql(string $quotedTable, string $quotedSchema): string
    {
        return "
            SELECT
                c.conname AS constraint_name,
                a.attname AS column_name,
                ft.relname AS foreign_table,
                fa.attname AS foreign_column,
                CASE c.confdeltype
                    WHEN 'c' THEN 'CASCADE'
                    WHEN 'n' THEN 'SET NULL'
                    WHEN 'd' THEN 'SET DEFAULT'
                    WHEN 'r' THEN 'RESTRICT'
                    ELSE 'NO ACTION'
                END AS delete_rule
            FROM pg_constraint c
            JOIN pg_class t ON t.oid = c.conrelid
            JOIN pg_namespace n ON n.oid = t.relnamespace
            JOIN pg_class ft ON ft.oid = c.confrelid
            JOIN LATERAL unnest(c.conkey, c.confkey) WITH ORDINALITY AS k(attnum, foreign_attnum, ord) ON true
            JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = k.attnum
            JOIN pg_attribute fa ON fa.attrelid = c.confrelid AND fa.attnum = k.foreign_attnum
            WHERE c.contype = 'f'
              AND t.relname = {$quotedTable}
              AND n.nspname = {$quotedSchema}
            ORDER BY c.conname, k.ord
        ";
    }
}
