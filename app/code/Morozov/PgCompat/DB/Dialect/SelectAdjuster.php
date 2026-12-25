<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB\Dialect;

use Magento\Framework\DB\Select;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;

/**
 * Gives GROUP BY, HAVING and ORDER BY the meaning they have in MySQL without ONLY_FULL_GROUP_BY, as Magento runs it.
 *
 * - A column that is neither grouped nor aggregated takes its value from any row of the group: any_value(),
 *   available since Postgres 16.
 * - HAVING may use the aliases of the selected columns.
 * - HAVING without GROUP BY and without aggregates filters rows, as WHERE does.
 * - ORDER BY may use aliases inside an expression.
 * - SELECT DISTINCT may be ordered by something that is not selected; it is added to the result.
 * - Two selected columns may have the same name; the rows are sorted by the last one, which is also the one that
 *   stays in a fetched row.
 * - Null is the lowest value.
 * - Rows come in the order of the primary key, which also decides between equal rows of a sorted select.
 * - An aggregate without GROUP BY makes one row; the other columns take their value from any row.
 *
 * TODO: the added column breaks a sorted DISTINCT select used as a subquery that has to return one column.
 * TODO: columns inside an expression that also has an aggregate, such as "price * SUM(qty)", stay as they are.
 */
class SelectAdjuster
{
    private const AGGREGATE = '(?:count|sum|min|max|avg|any_value|string_agg|array_agg|bool_and|bool_or|every'
        . '|bit_and|bit_or|stddev\w*|variance|var_\w+|jsonb?_(?:object_)?agg)';

    private const TEXT = "/'[^']*+(?:''[^']*+)*+'/";

    /** @var string[] Grouped terms without quotes, in lower case */
    private array $grouped = [];

    /** @var array<string, bool> Whether Postgres itself can derive the columns of a table from the grouped terms */
    private array $derived = [];

    /**
     * Change the parts of a select that Postgres reads differently
     *
     * @param Select $select
     * @return void
     */
    public function adjust(Select $select): void
    {
        if ($select->getPart(Select::UNION) || !$select->getPart(Select::FROM)) {
            return;
        }
        $this->recognizeExpressions($select);
        $select->setPart(Select::GROUP, $this->group($select));
        $this->grouped = array_map(fn ($term) => $this->normalize((string) $term), $select->getPart(Select::GROUP));
        $this->derived = [];
        $isTotal = $this->isTotal($select);
        if ($isTotal) {
            // One row, there is nothing to sort.
            $select->setPart(Select::ORDER, []);
        }
        if ($select->getPart(Select::ORDER)) {
            $this->replaceAliasesInOrder($select);
        }
        if ($isTotal) {
            $select->setPart(Select::COLUMNS, $this->columnsOfTotal($select));
        }
        if ($this->grouped) {
            $this->findDerivedTables($select);
            $select->setPart(Select::COLUMNS, $this->columns($select));
            $select->setPart(Select::ORDER, $this->order($select));
        }
        if ($select->getPart(Select::HAVING)) {
            $this->having($select);
        }
        if ($select->getPart(Select::ORDER)) {
            $this->sortByLastOfSameName($select);
            if ($select->getPart(Select::DISTINCT)) {
                $this->selectSortedValues($select);
            }
            $this->sortNullsFirst($select);
        }
    }

    /**
     * Mark known expressions, so that they are not quoted as names
     *
     * Zend takes a string for an expression only when it looks like NAME(...). IF(...) of MySQL does, but CASE and
     * some other Postgres versions do not and would be quoted as the name of a column.
     *
     * Only known expressions are accepted: a string in ORDER BY may come from a request and must stay quoted.
     *
     * @param Select $select
     * @return void
     */
    private function recognizeExpressions(Select $select): void
    {
        $known = [];
        foreach ($select->getPart(Select::COLUMNS) as [, $column]) {
            if ($column instanceof \Zend_Db_Expr) {
                $known[(string) $column] = true;
            }
        }
        $connection = $select->getConnection();
        $convert = static fn ($term) => is_string($term) && (isset($known[$term])
            || ($connection instanceof Postgres && $connection->isGeneratedExpression($term)))
                ? new \Zend_Db_Expr($term)
                : $term;
        $select->setPart(Select::GROUP, array_map($convert, $select->getPart(Select::GROUP)));
        $select->setPart(Select::ORDER, array_map(
            static fn ($term) => is_array($term) ? [$convert($term[0]), $term[1]] : $term,
            $select->getPart(Select::ORDER)
        ));
    }

    /**
     * Whether an aggregate without GROUP BY turns all rows into one, as in SELECT COUNT(*), name FROM t.
     *
     * @param Select $select
     * @return bool
     */
    public function isTotal(Select $select): bool
    {
        if ($select->getPart(Select::GROUP) || $select->getPart(Select::UNION) || !$select->getPart(Select::FROM)) {
            return false;
        }
        foreach ($select->getPart(Select::COLUMNS) as [, $column]) {
            $text = $column instanceof \Zend_Db_Expr ? $this->withoutSubqueries((string) $column) : '';
            if ($this->hasAggregate($text) && !preg_match('/\bover\s*\(/i', $text)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Unlike in a grouped select, a subquery that refers to the tables of the select always needs any_value() here.
     *
     * @param Select $select
     * @return array
     */
    private function columnsOfTotal(Select $select): array
    {
        $columns = $this->columns($select);
        foreach ($columns as $key => [, $column, $alias]) {
            $text = (string) $column;
            if ($column instanceof \Zend_Db_Expr && preg_match('/\(\s*select\b/i', $text)
                && !$this->hasAggregate($this->withoutSubqueries($text))
            ) {
                $columns[$key] = ['', $this->anyValue($select, '', $column), $alias];
            }
        }
        return $columns;
    }

    /**
     * Remove the subqueries from an expression
     *
     * @param string $sql
     * @return string
     */
    private function withoutSubqueries(string $sql): string
    {
        return (string) preg_replace('/\(\s*select\b(?:[^()]++|(\((?:[^()]++|(?1))*+\)))*+\)/i', '()', $sql);
    }

    /**
     * Leaves alone a select that has its own order, or returns something else than rows of its first table.
     *
     * @param Select $select
     * @return void
     */
    public function sortByPrimaryKey(Select $select): void
    {
        $from = $select->getPart(Select::FROM);
        $group = $select->getPart(Select::GROUP);
        if ($from && $group && !$select->getPart(Select::ORDER) && !$select->getPart(Select::UNION)) {
            // MySQL reads groups by an index or sorts them, Postgres may return them in any order.
            $select->order($group);
            return;
        }
        foreach ([Select::GROUP, Select::HAVING, Select::DISTINCT, Select::UNION] as $part) {
            if (!$from || $select->getPart($part)) {
                return;
            }
        }
        foreach ($select->getPart(Select::COLUMNS) as [, $column]) {
            // Some core selects write DISTINCT into the first column.
            if ($this->hasAggregate((string) $column) || preg_match('/^\s*distinct\b/i', (string) $column)) {
                return;
            }
        }
        $name = (string) array_key_first($from);
        $key = [];
        foreach ($this->tableColumns($select, $name) as $column) {
            if (!empty($column['PRIMARY'])) {
                $key[(int) ($column['PRIMARY_POSITION'] ?? 1)] = $column['COLUMN_NAME'];
            }
        }
        ksort($key);
        $direction = $this->directionOfKey($select, $from[$name]['tableName']);
        // After the order of the select itself, the key only decides between equal rows.
        foreach ($key as $column) {
            $select->order(trim($name . '.' . $column . ' ' . $direction));
        }
    }

    /**
     * Get the direction in which rows with equal values are sorted
     *
     * A list table sorted downwards by one column gives equal rows by the key downwards too. MySQL reads its index
     * backwards and returns them so, and the index of the list table ends with the key, so Postgres can do the same.
     *
     * @param Select $select
     * @param string|\Zend_Db_Expr|Select $table
     * @return string
     */
    private function directionOfKey(Select $select, $table): string
    {
        $order = $select->getPart(Select::ORDER);
        $connection = $select->getConnection();
        if (count($order) !== 1 || !is_string($table) || !$connection instanceof Postgres
            || !$connection->isListTable($table)
        ) {
            return '';
        }
        $term = reset($order);
        $direction = is_array($term) ? (string) $term[1] : $this->splitDirection($term)[1];
        return str_starts_with(strtoupper($direction), Select::SQL_DESC) ? Select::SQL_DESC : '';
    }

    /**
     * Replace aliases inside expressions of ORDER BY
     *
     * @param Select $select
     * @return void
     */
    private function replaceAliasesInOrder(Select $select): void
    {
        $aliases = $this->aliases($select);
        $order = $select->getPart(Select::ORDER);
        foreach ($order as $key => $term) {
            $value = is_array($term) ? $term[0] : $term;
            if (!$aliases || !$value instanceof \Zend_Db_Expr
                || in_array($this->normalize((string) $value), $this->grouped, true)
                || preg_match('/^[\w."`]+$/', trim((string) $value))) {
                continue;
            }
            $value = new \Zend_Db_Expr($this->replaceAliases((string) $value, $aliases));
            $order[$key] = is_array($term) ? [$value, $term[1]] : $value;
        }
        $select->setPart(Select::ORDER, $order);
    }

    /**
     * Select the sorted values, as DISTINCT requires
     *
     * @param Select $select
     * @return void
     */
    private function selectSortedValues(Select $select): void
    {
        $selected = [];
        $everything = false;
        foreach ($select->getPart(Select::COLUMNS) as [$table, $column, $alias]) {
            if ($column === Select::SQL_WILDCARD) {
                $described = $this->tableColumns($select, (string) $table);
                $everything = $everything || !$described;
                foreach ($described as $name) {
                    array_push($selected, strtolower($name['COLUMN_NAME']), strtolower("$table.$name[COLUMN_NAME]"));
                }
                continue;
            }
            $text = $this->normalize((string) $column);
            array_push($selected, $text, strtolower($table . '.' . $text), strtolower((string) $alias));
        }
        $columns = $select->getPart(Select::COLUMNS);
        foreach ($select->getPart(Select::ORDER) as $key => $term) {
            $value = is_array($term) ? $term[0] : $term;
            $text = $this->normalize((string) $value);
            $isName = (bool) preg_match('/^[\w.]+$/', $text);
            // Sorting at random must not turn equal rows into different ones.
            if (is_numeric($text) || in_array($text, $selected, true) || ($isName && $everything)
                || preg_match('/\brand(om)?\(/', $text)
            ) {
                continue;
            }
            $value = $value instanceof \Zend_Db_Expr ? $value : $select->getConnection()->quoteIdentifier($value);
            $columns[] = ['', new \Zend_Db_Expr($this->splitDirection($value)[0]), 'pgcompat_order_' . $key];
        }
        $select->setPart(Select::COLUMNS, $columns);
    }

    /**
     * Put NULL where MySQL has it
     *
     * MySQL treats null as the lowest value, Postgres as the highest. Columns that cannot be null are left alone,
     * because an index is not used for sorting when the place of nulls differs from its own.
     *
     * @param Select $select
     * @return void
     */
    private function sortNullsFirst(Select $select): void
    {
        $order = $select->getPart(Select::ORDER);
        foreach ($order as $key => $term) {
            $value = is_array($term) ? $term[0] : $term;
            [$text, $direction] = is_array($term) ? [(string) $value, $term[1]] : $this->splitDirection($value);
            if (is_numeric($text) || !$this->canBeNull($select, $this->normalize($text))) {
                continue;
            }
            $nulls = strtoupper($direction) === Select::SQL_DESC ? ' NULLS LAST' : ' NULLS FIRST';
            $order[$key] = [
                $value instanceof \Zend_Db_Expr ? new \Zend_Db_Expr($text) : $text,
                ($direction ?: Select::SQL_ASC) . $nulls,
            ];
        }
        $select->setPart(Select::ORDER, $order);
    }

    /**
     * Check whether a sorted value can be NULL
     *
     * @param Select $select
     * @param string $text
     * @return bool
     */
    private function canBeNull(Select $select, string $text): bool
    {
        if (!preg_match('/^(?:(\w+)\.)?(\w+)$/', $text, $name)) {
            // A list of several terms cannot be extended at its end.
            return !str_contains((string) preg_replace('/\((?:[^()]++|(?R))*+\)/', '', $text), ',');
        }
        foreach ($select->getPart(Select::COLUMNS) as [$table, $column, $alias]) {
            if ($name[1] === '' && strtolower((string) $alias) === $name[2]) {
                if ($column instanceof \Zend_Db_Expr) {
                    return true;
                }
                $name = ['', strtolower((string) $table), strtolower((string) $column)];
                break;
            }
        }
        foreach ($select->getPart(Select::FROM) as $table => $join) {
            if ($name[1] !== '' && $name[1] !== strtolower((string) $table)) {
                continue;
            }
            foreach ($this->tableColumns($select, (string) $table) as $column) {
                if (strtolower($column['COLUMN_NAME']) === $name[2]) {
                    return !empty($column['NULLABLE']) || $join['joinType'] === Select::LEFT_JOIN;
                }
            }
        }
        return false;
    }

    /**
     * Sort by the last of the columns with the same name
     *
     * @param Select $select
     * @return void
     */
    private function sortByLastOfSameName(Select $select): void
    {
        $found = [];
        foreach ($select->getPart(Select::COLUMNS) as [$table, $column, $alias]) {
            $found[strtolower((string) ($alias ?? $column))][] = $column instanceof \Zend_Db_Expr
                ? (string) $column
                : $select->getConnection()->quoteIdentifier(empty($table) ? $column : [$table, $column]);
        }
        $order = $select->getPart(Select::ORDER);
        foreach ($order as $key => $term) {
            [$text, $direction] = $this->splitDirection(is_array($term) ? $term[0] : $term);
            $same = $found[$this->normalize($text)] ?? [];
            if (count($same) > 1) {
                $value = new \Zend_Db_Expr(trim(end($same) . ' ' . $direction));
                $order[$key] = is_array($term) ? [$value, $term[1]] : $value;
            }
        }
        $select->setPart(Select::ORDER, $order);
    }

    /**
     * Split a sort term into its expression and direction
     *
     * @param mixed $value
     * @return string[] The expression and the direction core may have written into it
     */
    private function splitDirection($value): array
    {
        return preg_match('/^(.*\S)(?:\s+|(?<=\)))(ASC|DESC)\s*$/is', (string) $value, $match)
            ? [$match[1], strtoupper($match[2])]
            : [(string) $value, ''];
    }

    /**
     * Get the expressions behind the aliases
     *
     * @param Select $select
     * @return string[] Expressions by alias; columns selected under their own name are left out
     */
    private function aliases(Select $select): array
    {
        $aliases = [];
        foreach ($select->getPart(Select::COLUMNS) as [$table, $column, $alias]) {
            if ($alias !== null && $column !== $alias) {
                $aliases[strtolower($alias)] = $column instanceof \Zend_Db_Expr
                    ? '(' . $column . ')'
                    : $select->getConnection()->quoteIdentifier(empty($table) ? $column : [$table, $column]);
            }
        }
        return $aliases;
    }

    /**
     * Find the tables whose key is grouped
     *
     * @param Select $select
     * @return void
     */
    private function findDerivedTables(Select $select): void
    {
        foreach ($select->getPart(Select::FROM) as $name => $table) {
            $key = [];
            foreach ($this->tableColumns($select, (string) $name) as $column) {
                if (!empty($column['PRIMARY'])) {
                    $key[] = $column['COLUMN_NAME'];
                }
            }
            $this->derived[strtolower((string) $name)] = $key
                && !array_filter($key, fn (string $column) => !$this->isGrouped((string) $name, $column));
        }
    }

    /**
     * Describe a table of the select
     *
     * @param Select $select
     * @param string $name
     * @return array
     */
    private function tableColumns(Select $select, string $name): array
    {
        $table = $select->getPart(Select::FROM)[$name] ?? null;
        if (!$table || !is_string($table['tableName'])) {
            return [];
        }
        try {
            return $select->getConnection()->describeTable($table['tableName'], $table['schema']);
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Aggregate the columns that are not grouped
     *
     * @param Select $select
     * @return array
     */
    private function columns(Select $select): array
    {
        $columns = [];
        foreach ($select->getPart(Select::COLUMNS) as $entry) {
            [$table, $column, $alias] = $entry;
            if ($column === Select::SQL_WILDCARD) {
                array_push($columns, ...$this->wildcard($select, (string) $table));
                continue;
            }
            $name = (string) ($alias ?? ($column instanceof \Zend_Db_Expr ? '' : $column));
            $needsValue = $column instanceof \Zend_Db_Expr
                ? !$this->isGroupedName($name) && $this->expressionNeedsValue((string) $column)
                : !$this->isGrouped((string) $table, (string) $column) && !$this->isGroupedName($name)
                    && !$this->isDerived((string) $table);
            $columns[] = $needsValue
                ? ['', $this->anyValue($select, (string) $table, $column), $name === '' ? null : $name]
                : $entry;
        }
        return $columns;
    }

    /**
     * Replace a wildcard with the columns of its table
     *
     * @param Select $select
     * @param string $table
     * @return array
     */
    private function wildcard(Select $select, string $table): array
    {
        $entry = [$table, Select::SQL_WILDCARD, null];
        $described = $table === '' || $this->isDerived($table) ? [] : $this->tableColumns($select, $table);
        if (!$described) {
            return [$entry];
        }
        $columns = [];
        foreach ($described as $column) {
            $name = $column['COLUMN_NAME'];
            $columns[] = $this->isGrouped($table, $name)
                ? [$table, $name, null]
                : ['', $this->anyValue($select, $table, $name), $name];
        }
        return $columns;
    }

    /**
     * When several tables have the grouped column, MySQL takes the selected one and Postgres reports an ambiguity.
     *
     * @param Select $select
     * @return array
     */
    private function group(Select $select): array
    {
        $selected = [];
        foreach ($select->getPart(Select::COLUMNS) as [$table, $column, $alias]) {
            if (is_string($column) && $column !== Select::SQL_WILDCARD && $table && ($alias ?? $column) === $column) {
                $selected[$column] ??= $table . '.' . $column;
            }
        }
        return array_map(
            static fn ($term) => is_string($term) ? ($selected[$term] ?? $term) : $term,
            $select->getPart(Select::GROUP)
        );
    }

    /**
     * Aggregate the sort terms that are not grouped
     *
     * @param Select $select
     * @return array
     */
    private function order(Select $select): array
    {
        $names = [];
        foreach ($select->getPart(Select::COLUMNS) as [, $column, $alias]) {
            $names[] = strtolower((string) ($alias ?? $column));
        }
        $order = $select->getPart(Select::ORDER);
        foreach ($order as $key => $term) {
            $value = is_array($term) ? $term[0] : $term;
            $text = $this->normalize((string) $value);
            if (is_numeric($text) || in_array($text, $names, true) || in_array($text, $this->grouped, true)
                || !$this->expressionNeedsValue((string) $value)
            ) {
                continue;
            }
            $value = $value instanceof \Zend_Db_Expr ? $value : $select->getConnection()->quoteIdentifier($value);
            [$text, $direction] = $this->splitDirection($value);
            $wrapped = new \Zend_Db_Expr(trim('any_value(' . $text . ') ' . $direction));
            $order[$key] = is_array($term) ? [$wrapped, $term[1]] : $wrapped;
        }
        return $order;
    }

    /**
     * Take any value of the group
     *
     * @param Select $select
     * @param string $table
     * @param mixed $column
     * @return \Zend_Db_Expr
     */
    private function anyValue(Select $select, string $table, $column): \Zend_Db_Expr
    {
        if (!$column instanceof \Zend_Db_Expr) {
            $column = $select->getConnection()->quoteIdentifier($table === '' ? $column : [$table, $column]);
        }
        return new \Zend_Db_Expr('any_value(' . $column . ')');
    }

    /**
     * TODO: a condition that also has an aggregate is left as it is.
     *
     * @param string $having
     * @return string
     */
    private function ungroupedToAnyValue(string $having): string
    {
        if (!$this->grouped || $this->hasAggregate($having)) {
            return $having;
        }
        return (string) preg_replace_callback(
            '/\'(?:[^\']|\'\')*\'|(?<![\w".])"?([a-z_]\w*)"?\."?(\w+)"?(?![\w".(])/i',
            fn (array $match) => !isset($match[2]) || $this->isGrouped($match[1], $match[2])
                ? $match[0]
                : 'any_value(' . $match[0] . ')',
            $having
        );
    }

    /**
     * Change a HAVING without aggregates into a condition
     *
     * @param Select $select
     * @return void
     */
    private function having(Select $select): void
    {
        $having = implode(' ', $select->getPart(Select::HAVING));
        $hasAggregate = $this->hasAggregate($having);
        foreach ($select->getPart(Select::COLUMNS) as [, $column]) {
            $hasAggregate = $hasAggregate || $this->hasAggregate((string) $column);
        }
        $having = $this->replaceAliases($having, $this->aliases($select));
        if ($this->grouped || $hasAggregate) {
            $select->setPart(Select::HAVING, [$this->ungroupedToAnyValue($having)]);
            return;
        }
        $where = $select->getPart(Select::WHERE);
        $where[] = ($where ? Select::SQL_AND . ' ' : '') . '(' . $having . ')';
        $select->setPart(Select::WHERE, $where);
        $select->setPart(Select::HAVING, []);
    }

    /**
     * Names inside an aggregate, such as total in SUM(total), are columns even when an alias has the same name.
     *
     * @param string $sql
     * @param array $aliases
     * @return string
     */
    private function replaceAliases(string $sql, array $aliases): string
    {
        $pattern = "/'[^']*+(?:''[^']*+)*+'"
            . '|\b' . self::AGGREGATE . '\s*(\((?:[^()\']++|\'[^\']*+\'|(?1))*+\))'
            . '|(?<![\w."`])(?:"(\w+)"|`(\w+)`|([a-z_]\w*))(?!\s*[.(]|\w)/i';
        return preg_replace_callback($pattern, static function (array $match) use ($aliases) {
            $name = strtolower($match[4] ?? '') ?: strtolower($match[3] ?? '') ?: strtolower($match[2] ?? '');
            return $aliases[$name] ?? $match[0];
        }, $sql) ?? $sql;
    }

    /**
     * Check whether an expression has a column that is not grouped
     *
     * @param string $sql
     * @return bool
     */
    private function expressionNeedsValue(string $sql): bool
    {
        $text = strtolower((string) preg_replace(self::TEXT, "''", $sql));
        if ($this->hasAggregate($sql) || preg_match('/\bselect\b|\bover\s*\(|\.\s*\*/', $text)
            || in_array($this->normalize($sql), $this->grouped, true)
        ) {
            return false;
        }
        $text = str_replace(['"', '`'], '', $text);
        preg_match_all('/\b([a-z_]\w*)\.([a-z_]\w*)/', $text, $matches, PREG_SET_ORDER);
        foreach ($matches as [, $table, $column]) {
            if (!$this->isGrouped($table, $column) && !$this->isDerived($table)) {
                return true;
            }
        }
        if ($matches || (count($this->derived) === 1 && reset($this->derived))) {
            return false;
        }
        // Names without a table: anything that is not a function, a keyword or a number.
        preg_match_all('/(?<!:)\b[a-z_]\w*\b(?!\s*\()/', $text, $words);
        $keywords = ['null', 'true', 'false', 'case', 'when', 'then', 'else', 'end', 'is', 'not', 'and', 'or', 'in',
            'as', 'interval', 'date', 'timestamp', 'numeric', 'integer', 'text', 'between', 'like', 'distinct'];
        return (bool) array_diff($words[0], $keywords, $this->grouped, array_map(
            static fn (string $term) => substr((string) strrchr($term, '.'), 1),
            $this->grouped
        ));
    }

    /**
     * Check whether an expression has an aggregate function
     *
     * @param string $sql
     * @return bool
     */
    private function hasAggregate(string $sql): bool
    {
        return (bool) preg_match('/\b' . self::AGGREGATE . '\s*\(/i', (string) preg_replace(self::TEXT, "''", $sql));
    }

    /**
     * Check whether a column is grouped
     *
     * @param string $table
     * @param string $column
     * @return bool
     */
    private function isGrouped(string $table, string $column): bool
    {
        return in_array(strtolower("$table.$column"), $this->grouped, true) || $this->isGroupedName($column);
    }

    /**
     * Check whether a name is grouped
     *
     * @param string $name
     * @return bool
     */
    private function isGroupedName(string $name): bool
    {
        return $name !== '' && in_array(strtolower($name), $this->grouped, true);
    }

    /**
     * Check whether the grouped columns determine a table
     *
     * @param string $table
     * @return bool
     */
    private function isDerived(string $table): bool
    {
        return $this->derived[strtolower($table)] ?? false;
    }

    /**
     * Write an expression without quotes, spaces and capital letters
     *
     * @param string $sql
     * @return string
     */
    private function normalize(string $sql): string
    {
        return strtolower(str_replace(['"', '`', ' '], '', $sql));
    }
}
