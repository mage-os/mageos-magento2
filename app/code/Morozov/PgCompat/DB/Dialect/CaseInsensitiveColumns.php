<?php

declare(strict_types=1);

// phpcs:disable Magento2.Functions.StaticFunction -- functions without state

namespace Morozov\PgCompat\DB\Dialect;

/**
 * Columns people look records up by. MySQL ignores case there, so they are stored as citext.
 *
 * citext has no length, so the declared type is kept in the column comment for the schema comparison.
 *
 * TODO: other text columns stay case-sensitive in "=" comparisons, unlike on MySQL.
 */
class CaseInsensitiveColumns
{
    private const COLUMNS = [
        'admin_user' => ['email', 'username'],
        'catalog_product_entity' => ['sku'],
        'cms_block' => ['identifier'],
        'cms_page' => ['identifier'],
        'customer_entity' => ['email'],
        'directory_country_region' => ['code', 'default_name'],
        'directory_country_region_name' => ['name'],
        'newsletter_subscriber' => ['subscriber_email'],
        'quote' => ['customer_email'],
        'sales_order' => ['customer_email'],
        'salesrule_coupon' => ['code'],
        'url_rewrite' => ['request_path'],
    ];

    private const DEFAULT_TYPE = 'varchar(64)';

    /**
     * Finds the listed columns that still have to be converted.
     *
     * @return string
     */
    public static function pendingQuery(): string
    {
        $names = [];
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $names[] = sprintf("('%s', '%s')", $table, $column);
            }
        }
        return 'SELECT c.relname, a.attname, format_type(a.atttypid, a.atttypmod)'
            . ' FROM pg_attribute a JOIN pg_class c ON c.oid = a.attrelid'
            . " WHERE c.relnamespace = to_regnamespace('public') AND c.relkind = 'r'"
            . " AND a.atttypid = to_regtype('varchar') AND (c.relname, a.attname) IN (" . implode(', ', $names) . ')';
    }

    /**
     * Whether any listed column still has to be converted, as a part of a SELECT. Runs for every request.
     *
     * @return string
     */
    public static function anyPendingExpression(): string
    {
        $names = [];
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $names[] = sprintf("('%s', '%s')", $table, $column);
            }
        }
        return '(EXISTS (SELECT 1 FROM (VALUES ' . implode(', ', $names) . ') AS listed(table_name, column_name)'
            . " JOIN pg_attribute a ON a.attrelid = to_regclass('public.' || quote_ident(listed.table_name))"
            . ' AND a.attname = listed.column_name::name'
            . " WHERE a.atttypid = to_regtype('varchar') AND NOT a.attisdropped))::integer";
    }

    /**
     * Get the statements that convert a column
     *
     * @param string $table
     * @param string $column
     * @param string $type
     * @return string[]
     */
    public static function convertStatements(string $table, string $column, string $type): array
    {
        $type = str_replace('character varying', 'varchar', $type);
        return [
            sprintf(
                'ALTER TABLE %s ALTER COLUMN %s TYPE citext',
                PgIdentifier::quote($table),
                PgIdentifier::quote($column)
            ),
            sprintf(
                'COMMENT ON COLUMN %s.%s IS %s',
                PgIdentifier::quote($table),
                PgIdentifier::quote($column),
                PgIdentifier::quoteValue($type)
            ),
        ];
    }

    /**
     * The type the column was declared with.
     *
     * @param string|null $comment
     * @return string
     */
    public static function declaredType(?string $comment): string
    {
        return preg_match('/^varchar\(\d+\)$/', (string) $comment) ? $comment : self::DEFAULT_TYPE;
    }
}
