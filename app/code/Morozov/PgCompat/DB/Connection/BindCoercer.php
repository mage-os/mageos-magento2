<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB\Connection;

use Magento\Framework\DB\Statement\Parameter;
use Morozov\PgCompat\DB\Dialect\TextAsNumber;

/**
 * MySQL silently coerces PHP values on bind (booleans to 0/1, '' to 0 for numeric
 * columns, floats truncated into int columns); Postgres' typed driver does not and
 * rejects the mismatch outright. Core relies on the MySQL coercion in a lot of places
 * (boolean config flags bound as PHP bool, '' used as an unset-numeric sentinel), so
 * this reproduces it ahead of bind time using the column's real type from describeTable().
 *
 * Pure function of (describe array, bind array) - no adapter/connection dependency -
 * so it's straightforward to unit test independent of a live database.
 */
class BindCoercer
{
    private const NUMERIC_TYPES = ['smallint', 'int', 'integer', 'bigint', 'tinyint'];
    private const TEXT_AS_NUMBER_TYPES = [
        'smallint', 'int', 'integer', 'bigint', 'decimal', 'numeric', 'real', 'float', 'double', 'tinyint',
    ];
    private const TIMESTAMP_TYPES = ['timestamp', 'datetime'];
    private const TIMESTAMP_COLUMN_NAMES = ['update_time', 'created_at', 'updated_at', 'creation_time'];

    /**
     * Turn values into what the column types accept
     *
     * @param array $describe
     * @param array $bind
     * @return array
     */
    public function coerce(array $describe, array $bind): array
    {
        foreach ($bind as $col => $value) {
            if ($value === false) {
                $bind[$col] = 0;
                continue;
            }
            if ($value === true) {
                $bind[$col] = 1;
                continue;
            }
            if ($value instanceof \Zend_Db_Expr) {
                // Postgres takes dates chosen by a CASE for text.
                $type = strtolower((string) ($describe[$col]['DATA_TYPE'] ?? ''));
                if (in_array($type, self::TIMESTAMP_TYPES, true) && preg_match('/^[\s(]*CASE\b/i', (string) $value)) {
                    $bind[$col] = new \Zend_Db_Expr("CAST($value AS timestamp)");
                }
                continue;
            }
            $type = strtolower((string) ($describe[$col]['DATA_TYPE'] ?? ''));
            if ($type === 'blob' && $value instanceof Parameter) {
                $value = (string) $value;
            }
            if ($type === 'blob' && is_string($value)) {
                $bind[$col] = '\\x' . bin2hex($value);
                continue;
            }
            if (is_string($value) && !is_numeric($value) && in_array($type, self::TEXT_AS_NUMBER_TYPES, true)) {
                $value = $bind[$col] = TextAsNumber::read($value);
            }
            if ($value !== null && $value !== ''
                && is_numeric($value)
                && in_array($type, self::NUMERIC_TYPES, true)
                && (is_float($value) || str_contains((string) $value, '.'))
            ) {
                $bind[$col] = (int) round((float) $value);
                continue;
            }
            if (is_string($value) && $type === 'varchar' && !empty($describe[$col]['LENGTH'])) {
                // Without the strict mode MySQL cuts a text that is too long.
                $value = $bind[$col] = mb_substr($value, 0, (int) $describe[$col]['LENGTH']);
            }
            if ($value !== null && $value !== '') {
                continue;
            }
            $isTimestamp = in_array($type, self::TIMESTAMP_TYPES, true)
                || in_array($col, self::TIMESTAMP_COLUMN_NAMES, true);
            if ($isTimestamp) {
                $bind[$col] = !empty($describe[$col]['NULLABLE']) ? null : gmdate('Y-m-d H:i:s');
                continue;
            }
            if ($value === '' && $type === 'date') {
                $bind[$col] = null;
                continue;
            }
        }
        return $bind;
    }

    /**
     * Leave out an empty identity value, so that the sequence gives one
     *
     * @param array $describe
     * @param array $bind
     * @return array
     */
    public function omitNullIdentity(array $describe, array $bind): array
    {
        foreach ($bind as $col => $value) {
            if (($value === null || $value === '') && !empty($describe[$col]['IDENTITY'])) {
                unset($bind[$col]);
            }
        }
        return $bind;
    }
}
