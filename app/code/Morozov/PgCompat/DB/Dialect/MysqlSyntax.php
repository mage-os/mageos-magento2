<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line
// phpcs:disable Magento2.Functions.StaticFunction -- functions without state

namespace Morozov\PgCompat\DB\Dialect;

/**
 * Converts the MySQL syntax that core still writes by hand and that Postgres functions cannot stand in for.
 *
 * Quoted text is set aside first, so values and identifiers are never changed. Functions such as IF(),
 * FIND_IN_SET() and UTC_TIMESTAMP() are not handled here: {@see \Morozov\PgCompat\DB\Connection\CompatBootstrap}
 * creates them in the database.
 *
 * TODO: replace with a real tokenizer once core call sites are no longer edited.
 * TODO: INTERVAL with an expression instead of a number, TIMESTAMPDIFF(), and integer division (5/2 is 2 in Postgres).
 */
class MysqlSyntax
{
    private const QUOTED = '/\'[^\']*+(?:\'\'[^\']*+)*+\'|"[^"]*+(?:""[^"]*+)*+"|`[^`]*+`|\$\$.*?\$\$/s';

    /**
     * FIND_IN_SET() returns a number, and MySQL also takes that number as a whole condition.
     */
    private const FIND_IN_SET_CONDITION = '/\b(?:WHERE|AND|OR|NOT|ON|WHEN|HAVING)\b[\s(]*'
        . '\bFIND_IN_SET\s*(\((?:[^()]++|(?1))*+\))'
        . '(?=\s*(?:[);]|$|(?:AND|OR|THEN|GROUP|HAVING|ORDER|LIMIT|UNION|FOR|(?:LEFT|INNER|CROSS)?\s*JOIN|WHERE)\b))/i';

    private const NEEDS_WORK = '/`|\'0000-00-00|"\s*"|"\d{4}-|\bFIND_IN_SET\b|\bLIKE\b|\bREGEXP\b|\bINTERVAL\s+\d|\bAGAINST\b|^\s*DELETE\b.*\bLIMIT\b|^\s*INSERT\s+IGNORE\b|^\s*UPDATE\b.*\bJOIN\b/is';

    /** UPDATE table alias JOIN other ON condition SET alias.column = ... WHERE ... */
    private const UPDATE_JOIN = '/^\s*UPDATE\s+(?<table>\S+)(?:\s+(?:AS\s+)?(?<alias>(?!INNER\b|LEFT\b|RIGHT\b|CROSS\b|JOIN\b)\S+))?\s+(?:INNER\s+)?JOIN\s+'
        . '(?<from>(?:(?<list>\((?:[^()]++|(?&list))*\))|\S+)(?:\s+(?:AS\s+)?(?!ON\b)\S+)?)\s+ON\s+(?<on>(?:(?!\bJOIN\b).)+?)'
        . '\s+SET\s+(?<set>.+?)(?:\s+WHERE\s+(?<where>.+?))?[;\s]*$/is';

    /**
     * Translate MySQL syntax in a statement
     *
     * @param string $sql
     * @return string
     */
    public function toPostgres(string $sql): string
    {
        if (!preg_match(self::NEEDS_WORK, $sql) || preg_match('/^\s*SHOW\b/i', $sql)) {
            return $sql;
        }
        $quoted = [];
        $masked = preg_replace_callback(self::QUOTED, static function (array $match) use (&$quoted) {
            $text = $match[0];
            $quoted[] = match (true) {
                $text[0] === '`' => PgIdentifier::quote(substr($text, 1, -1)),
                // In MySQL double quotes can also hold a value; a blank name or a date can only be that.
                (bool) preg_match('/^"(?:\s*|\d{4}-\d\d-\d\d[^"]*)"$/', $text)
                    => "'" . substr($text, 1, -1) . "'",
                // Postgres has no zero date; the required columns get the same date when there is no value.
                (bool) preg_match('/^\'0000-00-00(?: 00:00:00)?\'$/', $text) => "'1970-01-01 00:00:00'",
                default => $text,
            };
            return "\x01" . (count($quoted) - 1) . "\x01";
        }, $sql);
        if ($masked === null) {
            throw new \RuntimeException('Cannot read SQL: ' . preg_last_error_msg());
        }

        $masked = self::updateFrom($masked);
        $masked = preg_replace(self::FIND_IN_SET_CONDITION, '$0 > 0', $masked);
        // MySQL compares text without regard to case unless BINARY is given.
        $masked = preg_replace(
            [
                '/\bBINARY\s+(\S+)\s+REGEXP\b/i',
                '/\bNOT\s+REGEXP\b/i',
                '/\bREGEXP\b/i',
                '/(?<!\()\s*\b(NOT\s+)?LIKE\b(?!\s+BINARY\b)/i',
                '/\bLIKE\s+BINARY\b/i',
                '/\bINTERVAL\s+(\d+)\s+(SECOND|MINUTE|HOUR|DAY|WEEK|MONTH|YEAR)\b/i',
                '/^(\s*)INSERT\s+IGNORE\s+(INTO\b.*?)[;\s]*$/is',
                '/^\s*DELETE\s+FROM\s+(\S+)\s+((?:(?:WHERE|ORDER\s+BY)\b.*?)?)\s*\bLIMIT\s+(\d+)[;\s]*$/is',
            ],
            [
                '$1 ~',
                '!~*',
                '~*',
                // The cast lets dates and numbers be compared as text, as MySQL does.
                '::text $1ILIKE',
                'LIKE',
                "INTERVAL '$1 $2'",
                '$1INSERT $2 ON CONFLICT DO NOTHING',
                'DELETE FROM $1 WHERE ctid = ANY (ARRAY(SELECT ctid FROM $1 $2 LIMIT $3))',
            ],
            $masked
        );
        $masked = preg_replace_callback(
            "/\bMATCH\s*\(([^)]*)\)\s*AGAINST\s*\(\s*\x01(\d+)\x01\s*\)/i",
            static function (array $match) use (&$quoted): string {
                $text = str_replace("''", "'", substr($quoted[(int) $match[2]], 1, -1));
                // Set aside like all other values: the text comes from the user.
                $quote = static function (string $value) use (&$quoted): string {
                    $quoted[] = "'" . str_replace("'", "''", $value) . "'";
                    return "\x01" . (count($quoted) - 1) . "\x01";
                };
                return TextSearchIndex::searchCondition(explode(',', $match[1]), $text, $quote);
            },
            $masked
        );
        // TODO: use a full-text index; this reads every row. Core searches only synonyms in this way.
        $masked = preg_replace(
            '/\bMATCH\s*\(([^)]*)\)\s*AGAINST\s*\(\s*(\S+?)(?:\s+(?:IN|WITH)\b[^)]*)?\s*\)/i',
            "(to_tsvector('simple', concat_ws(' ', $1)) @@ CAST("
                . "replace(CAST(plainto_tsquery('simple', $2) AS text), '&', '|') AS tsquery))",
            $masked
        );
        return preg_replace_callback("/\x01(\d+)\x01/", static fn (array $match) => $quoted[(int) $match[1]], $masked);
    }

    /**
     * Postgres names the other table in FROM, and the changed columns have no alias.
     *
     * @param string $sql
     * @return string
     */
    private static function updateFrom(string $sql): string
    {
        if (!preg_match(self::UPDATE_JOIN, $sql, $m)) {
            return $sql;
        }
        // Names inside brackets are read, not changed
        $set = preg_replace(
            '/(\((?:[^()]++|(?1))*\))(*SKIP)(*FAIL)|(^|,)(\s*)[^\s.,()]+\.(?=[^\s.,()]+\s*=)/',
            '$2$3',
            $m['set']
        );
        return sprintf(
            'UPDATE %s SET %s FROM %s WHERE (%s)%s',
            $m['table'] . ($m['alias'] !== '' ? ' AS ' . $m['alias'] : ''),
            $set,
            $m['from'],
            $m['on'],
            ($m['where'] ?? '') !== '' ? ' AND (' . $m['where'] . ')' : ''
        );
    }
}
