<?php

declare(strict_types=1);

// phpcs:disable Magento2.SQL.RawQuery -- the SQL itself is the purpose of this class

namespace Morozov\PgCompat\DB\Connection;

use Morozov\PgCompat\DB\Dialect\PgIdentifier;

/**
 * ON DUPLICATE KEY UPDATE reacts to every unique key of the table, ON CONFLICT only to the one it names.
 * When a row repeats another key, the statement is run again with that key named.
 *
 * TODO: rows of one statement that repeat different keys still fail; they need a statement per key.
 */
class OtherUniqueKey
{
    public const SQLSTATE = '23505';

    /** Marks a statement that was already changed, so that two keys do not take turns forever */
    private const MARK = ' /* other unique key */';

    /**
     * Use the violated unique key in ON CONFLICT
     *
     * @param string $sql
     * @param string $error
     * @param \PDO $connection
     * @return string|null The statement with the violated key, or null when the error is a real one
     */
    public function nameViolatedKey(string $sql, string $error, \PDO $connection): ?string
    {
        $start = strripos($sql, ' ON CONFLICT (');
        if ($start === false
            || str_ends_with($sql, self::MARK)
            || !preg_match('/^( ON CONFLICT \()[^()]+(\) DO UPDATE\b.*)$/is', substr($sql, $start), $clause)
            || !preg_match('/^\s*INSERT\s+INTO\s+(\S+)/i', $sql, $table)
            || !preg_match('/unique constraint "([^"]+)"/', $error, $key)
        ) {
            return null;
        }
        $columns = $connection->query(
            'SELECT a.attname FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid'
                . ' JOIN LATERAL unnest(i.indkey) WITH ORDINALITY AS k(attnum, ord) ON true'
                . ' JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = k.attnum'
                . ' WHERE i.indrelid = to_regclass(' . $connection->quote($table[1]) . ')'
                . ' AND c.relname = ' . $connection->quote($key[1]) . ' ORDER BY k.ord'
        )->fetchAll(\PDO::FETCH_COLUMN);
        if (!$columns) {
            return null;
        }
        return substr($sql, 0, $start) . $clause[1] . PgIdentifier::quoteList($columns) . $clause[2] . self::MARK;
    }
}
