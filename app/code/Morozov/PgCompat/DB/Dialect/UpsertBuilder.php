<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB\Dialect;

use Magento\Framework\DB\Adapter\AdapterInterface;

/**
 * Postgres' ON CONFLICT requires naming the exact unique/primary constraint the insert
 * would violate; MySQL's ON DUPLICATE KEY UPDATE / INSERT IGNORE need no such target.
 * This is the single place that infers a conflict target from the table's live index
 * list and renders the resulting ON CONFLICT clause, shared by every insert path
 * (insertOnDuplicate, INSERT ... ON DUPLICATE KEY UPDATE text, INSERT IGNORE,
 * insertFromSelect).
 */
class UpsertBuilder
{
    /** INSERT IGNORE skips a row that repeats any unique key, so no key is named */
    public const IGNORE = ' ON CONFLICT DO NOTHING';

    /**
     * Find the unique key that an insert can violate
     *
     * @param AdapterInterface $adapter
     * @param string $table
     * @param array $cols
     * @return string[] Column names forming the narrowest unique/primary index whose
     *                   columns are all present in $cols, or [] if none matches.
     */
    public function conflictTarget(AdapterInterface $adapter, string $table, array $cols): array
    {
        $indexes = $adapter->getIndexList(trim($table, '"'));
        $colSet = array_map('strtolower', $cols);
        $primary = [];
        foreach ($indexes as $index) {
            $type = $index['INDEX_TYPE'] ?? '';
            if ($type !== 'unique' && $type !== 'primary') {
                continue;
            }
            $indexColumns = $index['COLUMNS_LIST'] ?? [];
            if (!$indexColumns || array_diff(array_map('strtolower', $indexColumns), $colSet)) {
                continue;
            }
            if ($type === 'unique') {
                return $indexColumns;
            }
            $primary = $indexColumns;
        }
        return $primary;
    }

    /**
     * Puts the rows in one order for every process, by their key.
     *
     * A statement locks its rows one after another. Two processes that lock the same rows in a different order wait for
     * each other; Postgres notices that after a second (deadlock_timeout) and cancels one of them. In the same order
     * the second process just waits for the first. The order only has to be the same everywhere, not alphabetical.
     *
     * New rows also get their ids in this order. Core counts on the order it gave for URL rewrites, whose key is a
     * text, so with new ids only keys made of numbers are put in order: values of attributes, stock, prices.
     *
     * @param array[] $rows
     * @param string[] $key
     * @param bool $hasNewIds Whether the database gives ids to the new rows
     * @return array[]
     */
    public function inKeyOrder(array $rows, array $key, bool $hasNewIds = false): array
    {
        if (!$key || count($rows) < 2) {
            return $rows;
        }
        $columns = count(reset($rows));
        $order = [];
        foreach ($rows as $index => $row) {
            if (count($row) !== $columns) {
                return $rows;
            }
            $values = [];
            foreach ($key as $column) {
                $value = $row[$column] ?? '';
                if (!is_scalar($value) || ($hasNewIds && $value !== '' && !is_numeric($value))) {
                    return $rows;
                }
                // SKUs and emails that differ only in case are the same row.
                $value = strtolower((string) $value);
                // By length first: 9 comes before 10.
                $values[] = sprintf('%05d%s', strlen($value), $value);
            }
            $order[$index] = implode("\0", $values);
        }
        asort($order, SORT_STRING);
        return array_values(array_replace($order, $rows));
    }

    /**
     * Build ON CONFLICT
     *
     * @param string[] $conflictColumns
     * @param string[] $updateColumns Columns to overwrite with EXCLUDED.*; empty means DO NOTHING
     * @param string[] $expressions SQL to store per column, see updateExpression()
     * @return string
     */
    public function onConflictClause(array $conflictColumns, array $updateColumns, array $expressions = []): string
    {
        if (!$conflictColumns) {
            return '';
        }
        $target = PgIdentifier::quoteList($conflictColumns);
        if (!$updateColumns && !$expressions) {
            return self::IGNORE;
        }
        $assignments = [];
        foreach ($updateColumns as $column) {
            $quoted = PgIdentifier::quote($column);
            $assignments[] = $quoted . ' = EXCLUDED.' . $quoted;
        }
        foreach ($expressions as $column => $expression) {
            $assignments[] = PgIdentifier::quote($column) . ' = ' . $expression;
        }
        return " ON CONFLICT ($target) DO UPDATE SET " . implode(', ', $assignments);
    }

    /**
     * Translates the right side of "col = expression" in ON DUPLICATE KEY UPDATE.
     *
     * VALUES(col) is the new value there, EXCLUDED on Postgres. A bare column is the stored value; Postgres
     * calls it ambiguous, because EXCLUDED has a column with the same name, so it needs the table name.
     *
     * @param string $expression
     * @param string $table
     * @param string[] $columns Columns of the table
     * @return string
     */
    public function updateExpression(string $expression, string $table, array $columns): string
    {
        $names = [];
        foreach ($columns as $column) {
            $names[strtolower($column)] = $column;
        }
        $pattern = '/\'(?:[^\']|\'\')*\''
            . '|\bVALUES\s*\(\s*["`]?(?<new>\w+)["`]?\s*\)'
            . '|(?<![\w."`])(?<quote>["`]?)(?<name>[a-z_]\w*)\k<quote>(?![\w"`]|\s*[.(])/i';
        return (string) preg_replace_callback(
            $pattern,
            static function (array $match) use ($names, $table): string {
                if (($match['new'] ?? '') !== '') {
                    $column = $names[strtolower($match['new'])] ?? $match['new'];
                    return 'EXCLUDED.' . PgIdentifier::quote($column);
                }
                $column = $names[strtolower($match['name'] ?? '')] ?? null;
                return $column === null
                    ? $match[0]
                    : PgIdentifier::quote($table) . '.' . PgIdentifier::quote($column);
            },
            $expression
        );
    }
}
