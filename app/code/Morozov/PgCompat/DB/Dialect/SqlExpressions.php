<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line

namespace Morozov\PgCompat\DB\Dialect;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Statement\Parameter;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\Stdlib\DateTime;
use Morozov\PgCompat\DB\Connection\EmptyIdCondition;

/**
 * Magento AdapterInterface SQL expressions, in Postgres dialect.
 * Public methods stay on the adapter; Magento calls $connection->getIfNullSql() etc.
 */
class SqlExpressions implements ResetAfterRequestInterface
{
    /** @var array AdapterInterface::INTERVAL_* => Postgres INTERVAL/EXTRACT unit keyword */
    private const INTERVAL_UNITS = [
        AdapterInterface::INTERVAL_YEAR => 'YEAR',
        AdapterInterface::INTERVAL_MONTH => 'MONTH',
        AdapterInterface::INTERVAL_DAY => 'DAY',
        AdapterInterface::INTERVAL_HOUR => 'HOUR',
        AdapterInterface::INTERVAL_MINUTE => 'MINUTE',
        AdapterInterface::INTERVAL_SECOND => 'SECOND',
    ];

    private const REMEMBERED = 1000;

    /** @var array<string, bool> The latest CASE expressions made here */
    private array $generated = [];

    /**
     * @param DateTime $dateTime
     * @param EmptyIdCondition $emptyIdCondition
     */
    public function __construct(
        private readonly DateTime $dateTime,
        private readonly EmptyIdCondition $emptyIdCondition,
    ) {
    }

    /**
     * @inheritdoc
     */
    public function _resetState(): void
    {
        $this->generated = [];
    }

    /**
     * Turn a compared value into what Postgres accepts
     *
     * @param string $text
     * @param mixed $value
     * @return mixed
     */
    public function coerceQuoteIntoValue(string $text, mixed $value): mixed
    {
        if ($this->emptyIdCondition->isEmptyInList($text, $value)) {
            // MySQL reads an empty text as 0 in every comparison with a number.
            return 0;
        }
        if ((is_int($value) || is_float($value)) && $this->isInsideQuotedText($text)) {
            return new \Zend_Db_Expr((string) $value);
        }
        return $this->emptyIdCondition->coerceEqOrGt($text, $value);
    }

    /**
     * Check whether the placeholder is inside a quoted text
     *
     * Core also writes the placeholder inside a quoted text, as in REPLACE(value, ',?,', ','), where the number
     * must not get quotes of its own.
     *
     * @param string $text
     * @return bool
     */
    private function isInsideQuotedText(string $text): bool
    {
        return substr_count((string) strstr($text, '?', true), "'") % 2 === 1;
    }

    /**
     * Build a condition with two results
     *
     * @param mixed $expression
     * @param mixed $true
     * @param mixed $false
     * @return \Zend_Db_Expr
     */
    public function check($expression, $true, $false): \Zend_Db_Expr
    {
        $true = $this->unboundedValue($true);
        $false = $this->unboundedValue($false);
        if ($expression instanceof \Zend_Db_Expr || $expression instanceof Select) {
            $sql = sprintf('CASE WHEN (%s) THEN %s ELSE %s END', $expression, $true, $false);
        } else {
            $sql = sprintf('CASE WHEN %s THEN %s ELSE %s END', $expression, $true, $false);
        }
        if (count($this->generated) >= self::REMEMBERED) {
            array_shift($this->generated);
        }
        $this->generated[$sql] = true;
        return new \Zend_Db_Expr($sql);
    }

    /**
     * Core turns some expressions into strings and passes them to ORDER BY; this tells them from the name of a column.
     *
     * @param string $sql
     * @return bool
     */
    public function isGenerated(string $sql): bool
    {
        return isset($this->generated[$sql]);
    }

    /**
     * Core passes "~0" (MySQL's largest unsigned BIGINT) as "no limit". Postgres integers are signed, so ~0 is -1.
     *
     * @param mixed $value
     * @return mixed
     */
    private function unboundedValue(mixed $value): mixed
    {
        return $value === '~0' ? '9223372036854775807' : $value;
    }

    /**
     * Build an expression that replaces NULL
     *
     * @param mixed $expression
     * @param mixed $value
     * @return \Zend_Db_Expr
     */
    public function ifNull($expression, $value = 0): \Zend_Db_Expr
    {
        $value = $this->unboundedValue($value);
        if ($expression instanceof \Zend_Db_Expr || $expression instanceof Select) {
            $sql = sprintf('COALESCE((%s), %s)', $expression, $value);
        } else {
            $sql = sprintf('COALESCE(%s, %s)', $expression, $value);
        }
        return new \Zend_Db_Expr($sql);
    }

    /**
     * Build a CASE expression
     *
     * @param mixed $valueName
     * @param mixed $casesResults
     * @param mixed $defaultValue
     * @return \Zend_Db_Expr
     */
    public function caseSql($valueName, $casesResults, $defaultValue = null): \Zend_Db_Expr
    {
        $expression = 'CASE ' . $valueName;
        foreach ($casesResults as $case => $result) {
            $expression .= ' WHEN ' . $case . ' THEN ' . $result;
        }
        if ($defaultValue !== null) {
            $expression .= ' ELSE ' . $defaultValue;
        }
        $expression .= ' END';
        return new \Zend_Db_Expr($expression);
    }

    /**
     * Join texts
     *
     * @param AdapterInterface $adapter
     * @param array $data
     * @param mixed $separator
     * @return \Zend_Db_Expr
     */
    public function concat(AdapterInterface $adapter, array $data, $separator = null): \Zend_Db_Expr
    {
        if ($separator === null) {
            return new \Zend_Db_Expr(sprintf('(%s)', implode(' || ', $data)));
        }
        return new \Zend_Db_Expr(sprintf('CONCAT_WS(%s, %s)', $adapter->quote($separator), implode(', ', $data)));
    }

    /**
     * Get the length of a text
     *
     * @param mixed $string
     * @return \Zend_Db_Expr
     */
    public function length($string): \Zend_Db_Expr
    {
        return new \Zend_Db_Expr(sprintf('LENGTH(%s)', $string));
    }

    /**
     * Join the texts of a group
     *
     * @param AdapterInterface $adapter
     * @param mixed $expression
     * @param mixed $separator
     * @param mixed $orderBy
     * @param mixed $distinct
     * @return \Zend_Db_Expr
     */
    public function groupConcat(AdapterInterface $adapter, $expression, $separator = ',', $orderBy = null, $distinct = false): \Zend_Db_Expr
    {
        $sql = 'string_agg(' . ($distinct ? 'DISTINCT ' : '') . $expression . '::text, ' . $adapter->quote($separator);
        if ($orderBy !== null) {
            $sql .= ' ORDER BY ' . $orderBy;
        }
        return new \Zend_Db_Expr($sql . ')');
    }

    /**
     * Get the position of a value in a list
     *
     * @param mixed $expression
     * @param array $values
     * @return \Zend_Db_Expr
     */
    public function field($expression, array $values): \Zend_Db_Expr
    {
        $whens = [];
        $position = 1;
        foreach ($values as $value) {
            if ($value === '') {
                continue;
            }
            $whens[] = 'WHEN ' . $value . ' THEN ' . ($position++);
        }
        if (!$whens) {
            return new \Zend_Db_Expr('NULL');
        }
        return new \Zend_Db_Expr('(CASE ' . $expression . ' ' . implode(' ', $whens) . ' ELSE 0 END)');
    }

    /**
     * Get the smallest value, or NULL if one of them is NULL
     *
     * @param array $data
     * @return \Zend_Db_Expr
     */
    public function least(array $data): \Zend_Db_Expr
    {
        return $this->nullIfAnyIsNull('LEAST', $data);
    }

    /**
     * Get the largest value, or NULL if one of them is NULL
     *
     * @param array $data
     * @return \Zend_Db_Expr
     */
    public function greatest(array $data): \Zend_Db_Expr
    {
        return $this->nullIfAnyIsNull('GREATEST', $data);
    }

    /**
     * Postgres leaves NULL out of the comparison. In the stock index that would make a product without children salable.
     *
     * @param string $function
     * @param array $data
     * @return \Zend_Db_Expr
     */
    private function nullIfAnyIsNull(string $function, array $data): \Zend_Db_Expr
    {
        $values = implode(', ', $data);
        return new \Zend_Db_Expr("CASE WHEN num_nulls($values) = 0 THEN $function($values) END");
    }

    /**
     * Add an interval to a date
     *
     * @param mixed $date
     * @param mixed $interval
     * @param mixed $unit
     * @return \Zend_Db_Expr
     */
    public function dateAdd($date, $interval, $unit): \Zend_Db_Expr
    {
        return new \Zend_Db_Expr(sprintf('(%s + INTERVAL \'%s %s\')', $date, (int) $interval, $this->intervalUnit($unit)));
    }

    /**
     * Subtract an interval from a date
     *
     * @param mixed $date
     * @param mixed $interval
     * @param mixed $unit
     * @return \Zend_Db_Expr
     */
    public function dateSub($date, $interval, $unit): \Zend_Db_Expr
    {
        return new \Zend_Db_Expr(sprintf('(%s - INTERVAL \'%s %s\')', $date, (int) $interval, $this->intervalUnit($unit)));
    }

    /**
     * Format a date with a MySQL pattern
     *
     * @param AdapterInterface $adapter
     * @param mixed $date
     * @param mixed $format
     * @return \Zend_Db_Expr
     */
    public function dateFormat(AdapterInterface $adapter, $date, $format): \Zend_Db_Expr
    {
        $map = [
            '%Y' => 'YYYY', '%y' => 'YY',
            '%m' => 'MM', '%d' => 'DD',
            '%H' => 'HH24', '%h' => 'HH12',
            '%i' => 'MI', '%s' => 'SS',
            '%M' => 'Month', '%b' => 'Mon',
            '%D' => 'DDth', '%W' => 'Day', '%a' => 'Dy',
            '%p' => 'AM',
        ];
        return new \Zend_Db_Expr(sprintf('TO_CHAR(%s, %s)', $date, $adapter->quote(strtr($format, $map))));
    }

    /**
     * Get the date without the time
     *
     * @param mixed $date
     * @return \Zend_Db_Expr
     */
    public function datePart($date): \Zend_Db_Expr
    {
        return new \Zend_Db_Expr(sprintf('(%s)::date', $date));
    }

    /**
     * Get a part of a text
     *
     * @param mixed $stringExpression
     * @param mixed $pos
     * @param mixed $len
     * @return \Zend_Db_Expr
     */
    public function substring($stringExpression, $pos, $len = null): \Zend_Db_Expr
    {
        if ($len === null) {
            return new \Zend_Db_Expr(sprintf('SUBSTRING(%s, %s)', $stringExpression, $pos));
        }
        return new \Zend_Db_Expr(sprintf('SUBSTRING(%s, %s, %s)', $stringExpression, $pos, $len));
    }

    /**
     * Get the standard deviation of a sample
     *
     * @param mixed $expressionField
     * @return \Zend_Db_Expr
     */
    public function standardDeviation($expressionField): \Zend_Db_Expr
    {
        return new \Zend_Db_Expr(sprintf('STDDEV_SAMP(%s)', $expressionField));
    }

    /**
     * Get a part of a date
     *
     * @param mixed $date
     * @param mixed $unit
     * @return \Zend_Db_Expr
     */
    public function dateExtract($date, $unit): \Zend_Db_Expr
    {
        return new \Zend_Db_Expr(sprintf('EXTRACT(%s FROM %s)', $this->intervalUnit($unit), $date));
    }

    /**
     * Format a date for the database
     *
     * @param AdapterInterface $adapter
     * @param mixed $date
     * @param mixed $includeTime
     * @return \Zend_Db_Expr
     */
    public function formatDate(AdapterInterface $adapter, $date, $includeTime = true): \Zend_Db_Expr
    {
        $date = $this->dateTime->formatDate($date, $includeTime);
        if ($date === null) {
            return new \Zend_Db_Expr('NULL');
        }
        return new \Zend_Db_Expr($adapter->quote($date));
    }

    /**
     * Turn a value into the type of its column
     *
     * @param AdapterInterface $adapter
     * @param array $column
     * @param mixed $value
     * @return mixed
     */
    public function prepareColumnValue(AdapterInterface $adapter, array $column, $value)
    {
        if ($value instanceof \Zend_Db_Expr || $value instanceof Parameter) {
            return $value;
        }
        if (!isset($column['DATA_TYPE'])) {
            return $value;
        }
        if ($value === null && $column['NULLABLE']) {
            return null;
        }
        switch ($column['DATA_TYPE']) {
            case 'smallint':
            case 'int':
                $value = (int) $value;
                break;
            case 'bigint':
                if (!is_int($value)) {
                    $value = sprintf('%.0f', (float) $value);
                }
                break;
            case 'decimal':
                $precision = $column['PRECISION'] ?? 10;
                $scale = $column['SCALE'] ?? 0;
                $value = (float) sprintf('%' . ($precision - $scale) . '.' . $scale . 'F', $value);
                break;
            case 'float':
                $value = (float) sprintf('%F', $value);
                break;
            case 'date':
                $value = $this->formatDate($adapter, $value, false);
                break;
            case 'datetime':
            case 'timestamp':
                $value = $this->formatDate($adapter, $value);
                break;
            case 'varchar':
            case 'mediumtext':
            case 'text':
            case 'longtext':
                $value = (string) $value;
                if ($column['NULLABLE'] && $value === '') {
                    $value = null;
                }
                break;
        }
        return $value;
    }

    /**
     * Build a condition from the array that core uses
     *
     * @param AdapterInterface $adapter
     * @param mixed $fieldName
     * @param mixed $condition
     * @return mixed
     */
    public function prepareSqlCondition(AdapterInterface $adapter, $fieldName, $condition)
    {
        $conditionKeyMap = [
            'eq' => '{{fieldName}} = ?',
            'neq' => '{{fieldName}} != ?',
            'like' => '{{fieldName}} LIKE ?',
            'nlike' => '{{fieldName}} NOT LIKE ?',
            'in' => '{{fieldName}} IN(?)',
            'nin' => '{{fieldName}} NOT IN(?)',
            'is' => '{{fieldName}} IS ?',
            'notnull' => '{{fieldName}} IS NOT NULL',
            'null' => '{{fieldName}} IS NULL',
            'gt' => '{{fieldName}} > ?',
            'lt' => '{{fieldName}} < ?',
            'gteq' => '{{fieldName}} >= ?',
            'lteq' => '{{fieldName}} <= ?',
            'finset' => '? = ANY (string_to_array({{fieldName}}, \',\'))',
            'nfinset' => 'NOT (? = ANY (string_to_array({{fieldName}}, \',\')))',
            'regexp' => '{{fieldName}} REGEXP ?',
            'from' => '{{fieldName}} >= ?',
            'to' => '{{fieldName}} <= ?',
            'seq' => null,
            'sneq' => null,
        ];

        if (!is_array($condition)) {
            if ($condition === '') {
                $condition = $this->emptyIdCondition->coerceEqOrGt((string) $fieldName, $condition);
            }
            return $this->prepareQuotedSqlCondition(
                $adapter,
                $conditionKeyMap['eq'],
                is_int($condition) ? $condition : (string) $condition,
                $fieldName
            );
        }

        $key = key(array_intersect_key($condition, $conditionKeyMap));
        if (isset($condition['from']) || isset($condition['to'])) {
            $query = '';
            if (isset($condition['from'])) {
                $query = $this->prepareQuotedSqlCondition($adapter, $conditionKeyMap['from'], $condition['from'], $fieldName);
            }
            if (isset($condition['to'])) {
                $query .= empty($query) ? '' : ' AND ';
                $query .= $this->prepareQuotedSqlCondition($adapter, $conditionKeyMap['to'], $condition['to'], $fieldName);
            }
            return $query;
        }
        if (array_key_exists($key, $conditionKeyMap)) {
            $value = $condition[$key];
            if ($key === 'seq' || $key === 'sneq') {
                $key = $this->transformStringSqlCondition($key, $value);
            }
            if (($key === 'in' || $key === 'nin') && is_string($value)) {
                $value = explode(',', $value);
            }
            if ($key === 'in' && $this->emptyIdCondition->isEmptyInList((string) $fieldName, $value)) {
                $value = [0];
            }
            if ($key === 'eq' || $key === 'gt') {
                $value = $this->emptyIdCondition->coerceEqOrGt((string) $fieldName, $value);
            }
            return $this->prepareQuotedSqlCondition($adapter, $conditionKeyMap[$key], $value, $fieldName);
        }
        $queries = [];
        foreach ($condition as $orCondition) {
            $queries[] = sprintf('(%s)', $this->prepareSqlCondition($adapter, $fieldName, $orCondition));
        }
        return sprintf('(%s)', implode(' OR ', $queries));
    }

    /**
     * Put the field and the quoted value into a condition
     *
     * @param AdapterInterface $adapter
     * @param mixed $text
     * @param mixed $value
     * @param mixed $fieldName
     * @return string
     */
    private function prepareQuotedSqlCondition(AdapterInterface $adapter, $text, $value, $fieldName): string
    {
        return $adapter->quoteInto(str_replace('{{fieldName}}', (string) $fieldName, (string) $text), $value);
    }

    /**
     * Choose the condition for an empty or a filled text
     *
     * @param string $conditionKey
     * @param mixed $value
     * @return string
     */
    private function transformStringSqlCondition(string $conditionKey, $value): string
    {
        $value = (string) $value;
        if ($value === '') {
            return $conditionKey === 'seq' ? 'null' : 'notnull';
        }
        return $conditionKey === 'seq' ? 'eq' : 'neq';
    }

    /**
     * Get the Postgres name of an interval unit
     *
     * @param string $unit
     * @return string
     */
    private function intervalUnit(string $unit): string
    {
        if (!isset(self::INTERVAL_UNITS[$unit])) {
            throw new \Zend_Db_Exception(sprintf('Undefined interval unit "%s" specified', $unit));
        }
        return self::INTERVAL_UNITS[$unit];
    }
}
