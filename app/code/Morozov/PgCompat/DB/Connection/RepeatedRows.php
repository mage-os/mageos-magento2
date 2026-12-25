<?php

declare(strict_types=1);

// phpcs:disable Magento2.SQL.RawQuery -- the SQL itself is the purpose of this class

namespace Morozov\PgCompat\DB\Connection;

use Morozov\PgCompat\DB\Dialect\PgIdentifier;

/**
 * MySQL lets INSERT ... ON DUPLICATE KEY UPDATE receive the same key several times and keeps the last row.
 * Postgres refuses the whole statement, so it is run again with only the last row for each key.
 */
class RepeatedRows
{
    public const SQLSTATE = '21000';

    /**
     * Keep the last of the rows with the same key
     *
     * @param string $sql
     * @param \PDO $connection
     * @return string|null The statement without repeated keys, or null when it is some other kind of statement
     */
    public function keepLast(string $sql, \PDO $connection): ?string
    {
        $pattern = '/^\s*INSERT\s+INTO\s+(\S+)\s*\(([^()]+)\)\s*((?:SELECT|VALUES)\b.*)$/is';
        $end = strripos($sql, ' ON CONFLICT (');
        if ($end === false
            || !preg_match($pattern, substr($sql, 0, $end), $insert)
            || !preg_match('/^ ON CONFLICT \(([^()]+)\) DO UPDATE\b/i', substr($sql, $end), $conflict)
        ) {
            return null;
        }
        [, $table, $columns, $source] = $insert;
        $types = $this->types($connection, $table);
        $values = [];
        foreach (explode(',', $columns) as $column) {
            $name = trim($column, " \t\n\"");
            if (!isset($types[$name])) {
                return null;
            }
            $values[] = 's.' . PgIdentifier::quote($name) . '::' . $types[$name];
        }
        $keys = implode(', ', array_map(
            static fn (string $key) => 's.' . PgIdentifier::quote(trim($key, " \t\n\"")),
            explode(',', $conflict[1])
        ));
        return sprintf(
            'INSERT INTO %s (%s) SELECT DISTINCT ON (%s) %s FROM (SELECT r.*, row_number() OVER () FROM (%s) AS r)'
                . ' AS s (%s, pgcompat_row) ORDER BY %s, s.pgcompat_row DESC%s',
            $table,
            $columns,
            $keys,
            implode(', ', $values),
            $source,
            $columns,
            $keys,
            substr($sql, $end)
        );
    }

    /**
     * Get the types of the table columns
     *
     * @param \PDO $connection
     * @param string $table
     * @return array
     */
    private function types(\PDO $connection, string $table): array
    {
        return $connection->query(
            'SELECT attname, format_type(atttypid, atttypmod) FROM pg_attribute WHERE attnum > 0 AND NOT attisdropped'
                . ' AND attrelid = to_regclass(' . $connection->quote($table) . ')'
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
    }
}
