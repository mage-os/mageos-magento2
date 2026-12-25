<?php
declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line
// phpcs:disable Magento2.SQL.RawQuery -- the SQL itself is the purpose of this class

namespace Morozov\PgCompat\DB\Connection;

use Morozov\PgCompat\DB\Dialect\PgIdentifier;

/**
 * Magento turns the strict mode of MySQL off, so UPDATE keeps values in range. INSERT ... SELECT and an insert of
 * several rows then store the implicit default instead of NULL in a NOT NULL column, and the nearest allowed number
 * instead of one that does not fit the column.
 */
class NonStrictInsert
{
    /** NULL in a NOT NULL column, and a number out of range */
    public const SQLSTATES = ['23502', '22003'];

    /** A text selected for a number column */
    public const TEXT_AS_NUMBER = '/is of type (?:smallint|integer|bigint|numeric|real|double precision)'
        . ' but expression is of type (?:character varying|text|citext)'
        . '|invalid input syntax for type (?:smallint|integer|bigint|numeric|real|double precision):/';

    /** A select, or rows of values */
    private const SOURCE = 'SELECT\b.*|VALUES\s*(\((?:\'(?:[^\']|\'\')*+\'|[^()\']++|(?4))*+\))\s*(,.*)?';

    /** Asks for the ids of the new rows; stands at the end of the statement */
    public const RETURNING = ' RETURNING ';

    private const ALIAS = 'pgcompat_source';

    private const UPDATE_MARK = ' /* non-strict update */';

    /**
     * @var bool
     */
    private bool $hasText = false;

    /**
     * Fit the values into their columns as MySQL does without strict mode
     *
     * @param string $sql
     * @param \PDO $connection
     * @param bool $hasText Whether some number columns get their value from a text
     * @return string|null The statement with adjusted values, or null when MySQL would reject it too
     */
    public function adjustValues(string $sql, \PDO $connection, bool $hasText = false): ?string
    {
        $this->hasText = $hasText;
        if (preg_match('/^\s*UPDATE\b/i', $sql)) {
            return $this->adjustUpdate($sql, $connection);
        }
        $conflict = strripos($sql, ' ON CONFLICT');
        $end = $conflict === false ? strlen(rtrim($sql, "; \n")) : $conflict;
        if (preg_match('/' . self::RETURNING . '"\w+"$/D', $sql, $m)) {
            $end = strlen($sql) - strlen($m[0]);
        }
        if (str_contains($sql, self::ALIAS)
            || !preg_match('/^\s*INSERT\s+INTO\s+(\S+)\s*\(([^()]+)\)\s*(' . self::SOURCE . ')$/is', substr($sql, 0, $end), $m)
        ) {
            return null;
        }
        [, $table, $columns, $source] = $m;
        // MySQL rejects NULL in a required column when there is a single row.
        $isSingleRow = isset($m[4]) && !isset($m[5]);
        if ($isSingleRow && !$hasText) {
            return null;
        }
        $types = $this->columns($connection, $table);
        $values = [];
        foreach (explode(',', $columns) as $column) {
            $name = trim($column, " \t\n\"");
            if (!isset($types[$name])) {
                return null;
            }
            [$type, $required] = $types[$name];
            $values[] = $this->value(
                self::ALIAS . '.' . PgIdentifier::quote($name),
                $type,
                $required && !$isSingleRow
            );
        }
        return sprintf(
            'INSERT INTO %s (%s) SELECT %s FROM (%s) AS %s (%s)%s',
            $table,
            $columns,
            implode(', ', $values),
            $source,
            self::ALIAS,
            $columns,
            substr($sql, $end)
        );
    }

    /**
     * Fit the values of an update into their columns
     *
     * @param string $sql
     * @param \PDO $connection
     * @return string|null
     */
    private function adjustUpdate(string $sql, \PDO $connection): ?string
    {
        if (str_contains($sql, self::UPDATE_MARK)
            || !preg_match('/^\s*UPDATE\s+(\S+)(?:\s+AS\s+\S+)?\s+SET\s+/i', $sql, $m)
        ) {
            return null;
        }
        $types = $this->columns($connection, $m[1]);
        // One "column = expression" up to a comma, FROM, WHERE or the end, outside of brackets and quotes.
        $assignment = '/\G"?(\w+)"?\s*=\s*((?:\'(?:[^\']|\'\')*\'|"[^"]*"|(\((?:[^()\']++|\'(?:[^\']|\'\')*\'|(?3))*+\))'
            . '|(?!\s(?:FROM|WHERE)\s)[^,()\'"])+)(,\s*)?/i';
        $offset = strlen($m[0]);
        $set = [];
        do {
            if (!preg_match($assignment, $sql, $part, 0, $offset)
                || !isset($types[$part[1]])
                // Reading a number from a text repeats the expression, which would need the bound value again.
                || ($this->hasText && preg_match('/(?:^|[\s(,])[?:]\w*/', preg_replace('/\'[^\']*\'|::/', '', $part[2])))
            ) {
                return null;
            }
            $set[] = PgIdentifier::quote($part[1]) . ' = ' . $this->value('(' . trim($part[2]) . ')', ...$types[$part[1]]);
            $offset += strlen($part[0]);
        } while (($part[4] ?? '') !== '');
        return $m[0] . implode(', ', $set) . substr($sql, $offset) . self::UPDATE_MARK;
    }

    /**
     * Build the expression that fits a value into a type
     *
     * @param string $expression
     * @param string $type
     * @param bool $required
     * @return string
     */
    private function value(string $expression, string $type, bool $required): string
    {
        $limit = $this->limit($type);
        if ($limit !== null) {
            // LEAST and GREATEST skip NULL, so it is taken care of before they see it.
            $number = $this->number($expression);
            return $required
                ? "LEAST(GREATEST(COALESCE($number, 0), -$limit), $limit)"
                : "(SELECT CASE WHEN n IS NOT NULL THEN LEAST(GREATEST(n, -$limit), $limit) END FROM (SELECT $number AS n) AS number)";
        } elseif (in_array($type, ['real', 'double precision'], true)) {
            $expression = $this->hasText ? $this->number($expression) . '::' . $type : $expression . '::' . $type;
        } else {
            $expression .= '::' . $type;
        }
        $default = match (true) {
            !$required => null,
            in_array($type, ['real', 'double precision'], true) => '0',
            str_starts_with($type, 'character'), in_array($type, ['text', 'citext'], true) => "''",
            str_starts_with($type, 'timestamp') => "'1970-01-01 00:00:00'",
            default => null,
        };
        return $default === null ? $expression : "COALESCE($expression, $default)";
    }

    /**
     * As in MySQL, a text gives the number it starts with, or 0.
     *
     * @param string $expression
     * @return string
     */
    private function number(string $expression): string
    {
        if (!$this->hasText) {
            return $expression . '::numeric';
        }
        return "(CASE WHEN $expression IS NULL THEN NULL WHEN $expression::text = 'true' THEN 1 ELSE COALESCE(substring("
            . "$expression::text from '^\s*[-+]?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?')::numeric, 0) END)";
    }

    /**
     * Get the largest number that a type can hold
     *
     * @param string $type
     * @return string|null
     */
    private function limit(string $type): ?string
    {
        if (preg_match('/^numeric\((\d+),(\d+)\)$/', $type, $m)) {
            $whole = str_repeat('9', $m[1] - $m[2]) ?: '0';
            return $m[2] > 0 ? $whole . '.' . str_repeat('9', (int) $m[2]) : $whole;
        }
        return ['smallint' => '32767', 'integer' => '2147483647', 'bigint' => '9223372036854775807'][$type] ?? null;
    }

    /**
     * Get the types of the table columns
     *
     * @param \PDO $connection
     * @param string $table
     * @return array<string, array{0: string, 1: bool}> Type and whether the column is NOT NULL, by column name
     */
    private function columns(\PDO $connection, string $table): array
    {
        $rows = $connection->query(
            'SELECT attname, format_type(atttypid, atttypmod), attnotnull::int FROM pg_attribute'
                . ' WHERE attnum > 0 AND NOT attisdropped AND attrelid = to_regclass(' . $connection->quote($table) . ')'
        )->fetchAll(\PDO::FETCH_NUM);
        $columns = [];
        foreach ($rows as [$name, $type, $required]) {
            $columns[$name] = [$type, (bool) $required];
        }
        return $columns;
    }
}
