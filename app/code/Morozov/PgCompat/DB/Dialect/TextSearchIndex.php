<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line
// phpcs:disable Magento2.Functions.StaticFunction -- functions without state

namespace Morozov\PgCompat\DB\Dialect;

/**
 * Stands in for the FULLTEXT indexes that Magento declares on its admin grids and CMS tables.
 *
 * Short columns (names, emails, numbers) use pg_trgm, which holds every three letters of a text and finds any part of a
 * value: "gmail.com" in an email or the last digits of an order number. Addresses are long, and the same index on them
 * would be several times larger and slower to update, so they are searched by the beginning of a word.
 *
 * It is one index for all columns: a search over several columns can use an index only when each of them has one.
 */
class TextSearchIndex
{
    public const EXTENSION = 'pg_trgm';

    private const TRIGRAM = 'gin_trgm_ops';

    /**
     * Kilobytes of new rows that wait outside the index until they are added to it together.
     *
     * Every search reads the waiting rows too, and with the default of 4 MB the planner can prefer to read the whole
     * table after a large import. A shorter list is added more often: with 256 kB a load of orders takes 1.6 times longer.
     */
    private const WAITING_ROWS = 1024;

    private const LONG_COLUMN = '/_(address|full)$/';

    /**
     * Build CREATE INDEX for a text search
     *
     * @param string $indexName
     * @param string $quotedTable
     * @param string[] $columns
     * @return string
     */
    public static function createSql(string $indexName, string $quotedTable, array $columns): string
    {
        $expressions = array_map(static function (string $column): string {
            $quoted = PgIdentifier::quote($column);
            return self::isLong($column)
                ? '(' . self::words($quoted) . ')'
                : sprintf('(%s::text) %s', $quoted, self::TRIGRAM);
        }, $columns);
        return sprintf(
            'CREATE INDEX IF NOT EXISTS %s ON %s USING gin (%s) WITH (gin_pending_list_limit = %d)',
            PgIdentifier::quote($indexName),
            $quotedTable,
            implode(', ', $expressions),
            self::WAITING_ROWS
        );
    }

    /**
     * Condition that tells these indexes from all others; "ix" is pg_index.
     *
     * @return string
     */
    public static function detectSql(): string
    {
        return "EXISTS (SELECT 1 FROM pg_opclass oc WHERE oc.oid = ANY (ix.indclass) AND oc.opcname = '"
            . self::TRIGRAM . "')";
    }

    /**
     * Name of the column inside an indexed expression; "k" is the key of the index "ix".
     *
     * @return string
     */
    public static function columnNameSql(): string
    {
        return "regexp_replace(pg_get_indexdef(ix.indexrelid, k.ord::int, true),"
            . " 'to_tsvector\(''simple''::regconfig, |::text|[()\"]', '', 'g')";
    }

    /**
     * Every word has to be found in one of the columns.
     *
     * Core replaces "@" and "." in the searched text with "\_"; here it stands for any one character.
     *
     * @param string[] $columns SQL of the columns
     * @param string $text
     * @param callable $quote Turns a text into its SQL
     * @return string
     */
    public static function searchCondition(array $columns, string $text, callable $quote): string
    {
        $words = [];
        foreach (preg_split('/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $words[] = '(' . implode(' OR ', self::wordConditions($columns, $word, $quote)) . ')';
        }
        return $words ? '(' . implode(' AND ', $words) . ')' : '(FALSE)';
    }

    /**
     * Build the conditions that find a word
     *
     * @param string[] $columns
     * @param string $word
     * @param callable $quote
     * @return string[]
     */
    public static function wordConditions(array $columns, string $word, callable $quote): array
    {
        $parts = explode('\\_', $word);
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        $pattern = $quote('%' . implode('_', array_map(static fn ($part) => addcslashes($part, '\\%_'), $parts)) . '%');
        $beginning = $quote("'" . str_replace(['\\', "'"], ['\\\\', "''"], implode(' ', $parts)) . "':*");
        return array_map(static function (string $column) use ($pattern, $beginning): string {
            $column = trim($column);
            return self::isLong(trim($column, '"`'))
                ? self::words($column) . " @@ to_tsquery('simple', " . $beginning . ')'
                : $column . '::text ILIKE ' . $pattern;
        }, $columns);
    }

    /**
     * Check whether a column holds long texts
     *
     * @param string $column
     * @return bool
     */
    private static function isLong(string $column): bool
    {
        return (bool) preg_match(self::LONG_COLUMN, $column);
    }

    /**
     * Build the expression that splits a column into words
     *
     * @param string $column
     * @return string
     */
    private static function words(string $column): string
    {
        return "to_tsvector('simple', $column::text)";
    }
}
