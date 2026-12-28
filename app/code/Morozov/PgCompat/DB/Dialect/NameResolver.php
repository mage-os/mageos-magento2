<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB\Dialect;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\ExpressionConverter;

/**
 * Postgres identifiers are capped at 63 bytes, unlike MySQL/InnoDB's much longer limits,
 * and Magento constraint/index names are frequently table-name-agnostic (e.g. "UNQ_SKU"),
 * which collide once every table shares one flat schema namespace. This is the single
 * place that both shortens names and scopes them to their owning table.
 */
class NameResolver
{
    private const MAX_LENGTH = 63;

    /**
     * Shorten a name that is too long for Postgres
     *
     * @param string $name
     * @return string
     */
    public function fit(string $name): string
    {
        if (strlen($name) <= self::MAX_LENGTH) {
            return $name;
        }
        // Not used for security, and changing it would rename constraints in existing databases.
        // phpcs:ignore Magento2.Security.InsecureFunction
        return substr($name, 0, 55) . '_' . substr(md5($name), 0, 7);
    }

    /**
     * Get a constraint name that is unique in the schema
     *
     * @param string $tableName
     * @param string $rawName
     * @return string
     */
    public function constraintName(string $tableName, string $rawName): string
    {
        return $this->fit($tableName . '_' . $rawName);
    }

    /**
     * Get an index name that is unique in the schema
     *
     * @param string $rawName
     * @param string|null $tableName
     * @return string
     */
    public function relationName(string $rawName, ?string $tableName): string
    {
        $name = $tableName ? $tableName . '_' . $rawName : $rawName;
        return $this->fit($name);
    }

    /**
     * The name Magento gave to an index, from its name in the database (see relationName()).
     *
     * @param string $relationName
     * @param string $tableName
     * @param string[] $columns
     * @param string $type
     * @return string
     */
    public function indexName(string $relationName, string $tableName, array $columns, string $type): string
    {
        $prefix = match ($type) {
            AdapterInterface::INDEX_TYPE_UNIQUE => 'unq_',
            AdapterInterface::INDEX_TYPE_FULLTEXT => 'fti_',
            default => 'idx_',
        };
        $default = strtoupper(
            ExpressionConverter::shortenEntityName($tableName . '_' . implode('_', $columns), $prefix)
        );
        $generated = $this->fit($tableName . '_' . implode('_', $columns) . '_key');
        if (in_array($relationName, [$this->relationName($default, $tableName), $generated], true)) {
            return $default;
        }
        $name = str_starts_with($relationName, $tableName . '_')
            ? substr($relationName, strlen($tableName) + 1)
            : $relationName;
        return $name === strtoupper($name) ? $name : $relationName;
    }
}
