<?php

declare(strict_types=1);

// phpcs:disable Magento2.Functions.StaticFunction -- functions without state

namespace Morozov\PgCompat\DB\Dialect;

/**
 * The columns of the primary key at the end of an index of a list table, see {@see IndexOrder}.
 *
 * Their number is kept in the comment of the index. Magento reads the index without them, so it finds the columns it
 * declared and setup:upgrade sees no difference.
 */
class KeyEnding
{
    /**
     * Get the comment that marks an extended index
     *
     * @param int $columns
     * @return string
     */
    public static function comment(int $columns): string
    {
        return sprintf('PostGento: ends with %d of the primary key, for sorted lists', $columns);
    }

    /**
     * Get the SQL that reads the number of added columns
     *
     * @param string $index SQL of the oid of the index
     * @return string SQL of the number of columns that were added to the index
     */
    public static function countSql(string $index): string
    {
        return "COALESCE(substring(obj_description($index, 'pg_class') FROM '^PostGento: ends with (\\d+) ')::int, 0)";
    }
}
