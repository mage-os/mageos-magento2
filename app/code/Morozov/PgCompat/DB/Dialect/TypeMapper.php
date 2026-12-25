<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line
// phpcs:disable Magento2.Functions.StaticFunction -- functions without state

namespace Morozov\PgCompat\DB\Dialect;

use Magento\Framework\DB\Ddl\Table;

/**
 * Single source of truth for MySQL <-> Postgres type mapping.
 *
 * Two independent callers need this decision table:
 *  - {@see ColumnDefinitionBuilder} builds DDL from Magento's structured Table/Column
 *    options (Table::TYPE_* constants), so it needs the *forward* mapping keyed by
 *    those constants.
 *  - Schema introspection (describeTable, declarative-schema readers) needs the
 *    *reverse* mapping, from a live Postgres catalog type back to the MySQL type name
 *    Magento's core code expects to see in a DESCRIBE-shaped array.
 *
 * A third, purely textual form ({@see keywordPattern}) exists only for the legacy
 * fragment-translation fallback in MysqlToPostgres, which receives already-rendered
 * MySQL SQL text (from declarative-schema Definition processors) rather than a DTO -
 * that seam cannot use the DTO-based mapping below, only a regex over type keywords.
 */
class TypeMapper
{
    /**
     * Whole seconds, as in MySQL. Magento cannot parse a date that has a fraction.
     */
    public const DATETIME = 'timestamp(0)';

    /**
     * CURRENT_TIMESTAMP as in MySQL: the time of the statement, not of the start of the transaction,
     * and without the fraction of a second, which Postgres would round, possibly into the future.
     */
    public const NOW = "date_trunc('second', statement_timestamp()::timestamp)";

    /**
     * Forward mapping: Magento DDL type constant -> bare Postgres type (no length/precision).
     *
     * @param string $ddlType
     * @param array $options
     * @return string
     */
    public function toPostgres(string $ddlType, array $options): string
    {
        return match ($ddlType) {
            Table::TYPE_BOOLEAN => 'smallint',
            Table::TYPE_SMALLINT => 'smallint',
            Table::TYPE_INTEGER => $this->isUnsigned($options) ? 'bigint' : 'integer',
            Table::TYPE_BIGINT => 'bigint',
            Table::TYPE_FLOAT => 'real',
            Table::TYPE_NUMERIC, Table::TYPE_DECIMAL => $this->numeric($options),
            Table::TYPE_DATE => 'date',
            Table::TYPE_TIMESTAMP, Table::TYPE_DATETIME => self::DATETIME,
            Table::TYPE_TEXT => $this->textOrVarchar($options),
            Table::TYPE_BLOB, Table::TYPE_VARBINARY => 'bytea',
            default => throw new \Zend_Db_Exception("Unsupported column type '$ddlType'"),
        };
    }

    /**
     * Check whether a column is unsigned
     *
     * @param array $options
     * @return bool
     */
    private function isUnsigned(array $options): bool
    {
        return !empty($options['UNSIGNED']);
    }

    /**
     * Get the type of a decimal column
     *
     * @param array $options
     * @return string
     */
    private function numeric(array $options): string
    {
        $precision = 10;
        $scale = 0;
        if (!empty($options['LENGTH']) && preg_match('#^\(?(\d+),(\d+)\)?$#', (string) $options['LENGTH'], $m)) {
            $precision = (int) $m[1];
            $scale = (int) $m[2];
        } else {
            if (isset($options['PRECISION']) && is_numeric($options['PRECISION'])) {
                $precision = (int) $options['PRECISION'];
            }
            if (isset($options['SCALE']) && is_numeric($options['SCALE'])) {
                $scale = (int) $options['SCALE'];
            }
        }
        return sprintf('numeric(%d,%d)', $precision, $scale);
    }

    /**
     * Get the type of a text column by its length
     *
     * @param array $options
     * @return string
     */
    private function textOrVarchar(array $options): string
    {
        $length = $this->textSize($options['LENGTH'] ?? null);
        return $length <= 255 ? sprintf('varchar(%d)', $length) : 'text';
    }

    /**
     * Table definitions may give a text size with a unit, such as "64k" or "16M".
     *
     * @param mixed $size
     * @return int
     */
    private function textSize(mixed $size): int
    {
        $size = trim((string) $size);
        $unit = match (strtolower(substr($size, -1))) {
            'k' => 1024,
            'm' => 1024 ** 2,
            'g' => 1024 ** 3,
            default => 1,
        };
        return (int) $size * $unit ?: Table::DEFAULT_TEXT_SIZE;
    }

    /**
     * Get the MySQL type of a Postgres column
     *
     * Reverse mapping: a live Postgres catalog type -> [DATA_TYPE, COLUMN_TYPE] the way
     * Magento core expects them from a MySQL DESCRIBE (e.g. 'int' not 'int4').
     *
     * @param string $pgType
     * @param string $completeType
     * @return array{0: string, 1: string}
     */
    public function toMagentoType(string $pgType, string $completeType): array
    {
        $pgType = strtolower($pgType);
        $completeType = strtolower($completeType);
        return match (true) {
            $pgType === 'int2' => ['smallint', 'smallint(6)'],
            $pgType === 'int8' => ['bigint', 'bigint(20)'],
            $pgType === 'int4', $pgType === 'int' => ['int', 'int(11)'],
            $pgType === 'numeric', $pgType === 'decimal' => $this->reverseNumeric($completeType),
            $pgType === 'float4', $pgType === 'real' => ['float', 'float'],
            $pgType === 'float8', $pgType === 'double precision' => ['double', 'double'],
            $pgType === 'varchar', $pgType === 'bpchar' => $this->reverseVarchar($completeType),
            $pgType === 'text' => ['text', 'text'],
            $pgType === 'timestamp' && str_starts_with($completeType, self::DATETIME) => ['datetime', 'datetime'],
            $pgType === 'timestamp', $pgType === 'timestamptz' => ['timestamp', 'timestamp'],
            $pgType === 'date' => ['date', 'date'],
            $pgType === 'bytea' => ['blob', 'blob'],
            $pgType === 'json', $pgType === 'jsonb' => ['json', 'json'],
            $pgType === 'bool', $pgType === 'boolean' => ['smallint', 'smallint(6)'],
            default => ['text', 'text'],
        };
    }

    /**
     * Get the Table::TYPE_* constant of a MySQL type
     *
     * Core expects the native name ('int', 'varchar', 'double') from describeTable(), and toMagentoType() gives it.
     * Table::addColumn() accepts only its own constants. createTableByDdl() reads one and writes the other, so it needs
     * this step, as Mysql::getColumnCreateByDescribe() does with _getColumnTypeByDdl().
     *
     * @param string $rawType
     * @return string
     */
    public function ddlTypeForRawType(string $rawType): string
    {
        return match ($rawType) {
            'int' => Table::TYPE_INTEGER,
            'double' => Table::TYPE_FLOAT,
            'varchar' => Table::TYPE_TEXT,
            'json' => Table::TYPE_TEXT,
            default => $rawType,
        };
    }

    /**
     * Get the MySQL type of a numeric column
     *
     * @param string $completeType
     * @return array
     */
    private function reverseNumeric(string $completeType): array
    {
        if (preg_match('/numeric\((\d+),(\d+)\)/', $completeType, $m)) {
            return ['decimal', sprintf('decimal(%d,%d)', $m[1], $m[2])];
        }
        return ['decimal', 'decimal(10,0)'];
    }

    /**
     * Get the MySQL type of a text column
     *
     * @param string $completeType
     * @return array
     */
    private function reverseVarchar(string $completeType): array
    {
        if (preg_match('/\((\d+)\)/', $completeType, $m)) {
            return ['varchar', 'varchar(' . $m[1] . ')'];
        }
        return ['text', 'text'];
    }

    /**
     * Forward mapping: declarative-schema column type key (Dto\Column::getType(), also
     * DefinitionAggregator's dispatch key - 'int', 'bigint', 'decimal', 'text', ...) ->
     * bare Postgres type. Precision/scale/length are a separate concern (Real/
     * StringBinary each append their own), and 'int' widens to bigint when unsigned for
     * the same reason the Table-DDL forward mapping does: MySQL's unsigned int range
     * doesn't fit Postgres' signed integer.
     *
     * @param string $type
     * @param bool $unsigned
     * @return string
     */
    public function declarativeTypeToPostgres(string $type, bool $unsigned = false): string
    {
        return match ($type) {
            'boolean' => 'smallint',
            'smallint', 'tinyint' => 'smallint',
            'int' => $unsigned ? 'bigint' : 'integer',
            'bigint' => 'bigint',
            'decimal' => 'numeric',
            'float' => 'real',
            'double' => 'double precision',
            'text', 'mediumtext', 'longtext' => 'text',
            'blob', 'mediumblob', 'longblob' => 'bytea',
            'datetime', 'timestamp' => self::DATETIME,
            'date' => 'date',
            'char' => 'char',
            'varchar' => 'varchar',
            'binary', 'varbinary' => 'bytea',
            'json' => 'jsonb',
            default => throw new \Zend_Db_Exception("Unsupported declarative-schema column type '$type'"),
        };
    }

    /**
     * Regex replacements applied to raw MySQL SQL text arriving from seams that only hand
     * us a pre-rendered string (declarative-schema Definition processors, MODIFY COLUMN
     * fragments). Ordered: longer/more specific patterns first.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public function keywordReplacements(): array
    {
        return [
            ['/\bBIGINT\s+UNSIGNED\b(\s*\(\s*\d+\s*\))?/i', 'bigint'],
            ['/\bINT(?:EGER)?\s+UNSIGNED\b(\s*\(\s*\d+\s*\))?/i', 'bigint'],
            ['/\s+UNSIGNED\b/i', ''],
            ['/\bTINYINT\s*\(\s*1\s*\)/i', 'smallint'],
            ['/\bTINYINT\b(\s*\(\s*\d+\s*\))?/i', 'smallint'],
            ['/\bMEDIUMINT\b(\s*\(\s*\d+\s*\))?/i', 'integer'],
            ['/\bBIGINT\b(\s*\(\s*\d+\s*\))?/i', 'bigint'],
            ['/\bINT\b(\s*\(\s*\d+\s*\))?/i', 'integer'],
            ['/\bINTEGER\s*\(\s*\d+\s*\)/i', 'integer'],
            ['/\bSMALLINT\b(\s*\(\s*\d+\s*\))?/i', 'smallint'],
            ['/\bDOUBLE(\s+PRECISION)?\b/i', 'double precision'],
            ['/\bFLOAT\b(\s*\(\s*\d+\s*(,\s*\d+\s*)?\))?/i', 'real'],
            ['/\bDECIMAL\b/i', 'numeric'],
            ['/(?<!["`\'])\b(?:DATETIME|TIMESTAMP)\b(?!\s*\()/i', self::DATETIME],
            ['/\bLONGTEXT\b|\bMEDIUMTEXT\b|\bTINYTEXT\b/i', 'text'],
            ['/\bLONGBLOB\b|\bMEDIUMBLOB\b|\bBLOB\b|\bVARBINARY\s*\(\s*\d+\s*\)|\bBINARY\s*\(\s*\d+\s*\)/i', 'bytea'],
            ['/\bJSON\b/i', 'jsonb'],
            ['/\bBOOLEAN\b|\bbool\b/i', 'smallint'],
        ];
    }

    /**
     * A column default as Postgres reports it, written the way Magento declares it.
     *
     * @param string|null $default
     * @return string|null
     */
    public static function declaredDefault(?string $default): ?string
    {
        return $default !== null && preg_match("/^date_trunc\('second'(?:::text)?, \(?statement_timestamp\(\)\)?::timestamp(?: without time zone)?\)$/i", $default)
            ? 'CURRENT_TIMESTAMP'
            : $default;
    }
}
