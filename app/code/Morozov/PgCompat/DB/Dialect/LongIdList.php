<?php
declare(strict_types=1);

namespace Morozov\PgCompat\DB\Dialect;

/**
 * Postgres prepares an IN list anew for every row when it looks the rows up by index inside a join. With thousands of
 * ids, as in a full reindex, that takes almost all the time of the query. The bounds of the list let it use the index,
 * and the list itself is then checked through a hash table that is built once.
 *
 * The list is one array, which Postgres reads twice as fast as the same numbers one by one. "+ 0::bigint" keeps the
 * list out of the index and gives both sides one type, as the hash table needs.
 */
class LongIdList
{
    private const MIN_IDS = 1000;

    /** From here on the preparation for one row takes longer than reading many rows that are not in the list */
    private const ALWAYS_FROM = 10000;

    private const CONDITION = '/^\s*((?:"?\w+"?\.)?"?\w+"?)\s+IN\s*\(\s*\?\s*\)\s*$/i';

    /**
     * Build a shorter condition for a long list of ids
     *
     * @param string $text
     * @param array $ids Values that the caller declared as integers
     * @return string|null Null when the plain list is better: it is short, or its ids are far from each other
     */
    public function condition(string $text, array $ids): ?string
    {
        if (count($ids) < self::MIN_IDS || !preg_match(self::CONDITION, $text, $m)) {
            return null;
        }
        $ids = array_unique(array_map('intval', $ids));
        $min = min($ids);
        $max = max($ids);
        $between = sprintf('%1$s >= %2$d AND %1$s <= %3$d', $m[1], $min, $max);
        $span = $max - $min + 1;
        if ($span === count($ids)) {
            return "($between)";
        }
        // Reading the whole span must not cost much more than reading the listed rows.
        return $span > 2 * count($ids) && count($ids) < self::ALWAYS_FROM
            ? null
            : sprintf("(%s AND %s + 0::bigint = ANY('{%s}'::bigint[]))", $between, $m[1], implode(',', $ids));
    }
}
