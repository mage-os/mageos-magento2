<?php
declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line

namespace Morozov\PgCompat\DB\Connection;

use Morozov\PgCompat\DB\Dialect\TextAsNumber;

/**
 * MySQL reads text compared with a number as a number: '' and 'abc' are 0, '12abc' is 12. Postgres rejects
 * such text (SQLSTATE 22P02), so the rejected value is replaced with the number MySQL would have used.
 */
class NumberComparison
{
    /** Not a number, and a number that does not fit the type of the column */
    public const SQLSTATES = ['22P02', '22003'];

    private const ERROR = '/(?:invalid input syntax for type (?:smallint|integer|bigint|numeric|real|double precision): '
        . '"(?<value>.*?)"|value "(?<large>-?\d+)" is out of range for type \w+)\s*\n(?<label>LINE \d+: )(?<line>[^\n]*)\n(?<indent> *)\^/s';

    private const LEFT_SIDE = '/(?:"?\w+"?\.)?"?\w+"?\s*(?:=|<>|!=|<=|>=|<|>|\bIN\s*\([^()]*)\s*$/i';

    /**
     * Repeat a rejected comparison of a number and a text with a number
     *
     * @param string $sql
     * @param array $bind
     * @param string $error
     * @return array{0: string, 1: array}|null The query and its bind, or null when the error is about something else
     */
    public function withNumber(string $sql, array $bind, string $error): ?array
    {
        if (!preg_match('/^[\s(]*SELECT\b/i', $sql) || !preg_match(self::ERROR, $error, $m)) {
            return null;
        }
        // The caret stands under the rejected value; the line starts with a "LINE 1: " label.
        $before = mb_substr($m['line'], 0, max(0, strlen($m['indent']) - strlen($m['label'])));
        if (!preg_match(self::LEFT_SIDE, $before, $left)) {
            return null;
        }
        $pattern = '/(?<![\w".])' . preg_quote($left[0], '/') . '\K(?:\'(?<text>(?:[^\']|\'\')*)\'|:(?<name>\w+)|(?<mark>\?))/';
        if (!preg_match($pattern, $sql, $found, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL)) {
            return null;
        }
        [$token, $offset] = $found[0];
        $key = null;
        if ($found['text'][0] !== null) {
            $value = str_replace("''", "'", $found['text'][0]);
        } else {
            $key = $this->bindKey($sql, $offset, $found['name'][0], $bind);
            $value = $key === null ? null : (string) $bind[$key];
        }
        if ($value !== ($m['value'] ?: $m['large'])) {
            return null;
        }
        $sql = substr_replace($sql, TextAsNumber::read($value), $offset, strlen($token));
        if ($key !== null) {
            $bind = $this->withoutKey($sql, $bind, $key, $found['name'][0]);
        }
        return [$sql, $bind];
    }

    /**
     * Find the bind key of a placeholder
     *
     * @param string $sql
     * @param int $offset
     * @param string|null $name
     * @param array $bind
     * @return int|string|null
     */
    private function bindKey(string $sql, int $offset, ?string $name, array $bind): int|string|null
    {
        if ($name !== null) {
            foreach ([$name, ':' . $name] as $key) {
                if (array_key_exists($key, $bind)) {
                    return $key;
                }
            }
            return null;
        }
        $position = substr_count((string) preg_replace('/\'(?:[^\']|\'\')*\'/', '', substr($sql, 0, $offset)), '?');
        return array_key_exists($position, $bind) ? $position : null;
    }

    /**
     * Remove a value that the statement does not use any more
     *
     * @param string $sql
     * @param array $bind
     * @param int|string $key
     * @param string|null $name
     * @return array
     */
    private function withoutKey(string $sql, array $bind, int|string $key, ?string $name): array
    {
        if ($name === null) {
            unset($bind[$key]);
            return array_values($bind);
        }
        if (!preg_match('/:' . $name . '\b/', $sql)) {
            unset($bind[$key]);
        }
        return $bind;
    }
}
