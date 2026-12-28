<?php

declare(strict_types=1);

// phpcs:disable Magento2.Functions.StaticFunction -- functions without state

namespace Morozov\PgCompat\DB\Dialect;

/**
 * Postgres identifier/value quoting shared by every dialect builder.
 *
 * Kept dependency-free (no adapter/PDO) so the DDL builders can be unit tested
 * without a database connection.
 */
class PgIdentifier
{
    /**
     * Quote a name
     *
     * @param string $identifier
     * @return string
     */
    public static function quote(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }

    /**
     * Quote a list of names
     *
     * @param array $identifiers
     * @return string
     */
    public static function quoteList(array $identifiers): string
    {
        return implode(', ', array_map([self::class, 'quote'], $identifiers));
    }

    /**
     * Quote a text value
     *
     * @param string $value
     * @return string
     */
    public static function quoteValue(string $value): string
    {
        return "'" . str_replace("'", "''", $value) . "'";
    }
}
