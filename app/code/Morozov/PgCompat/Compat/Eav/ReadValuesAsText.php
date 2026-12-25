<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Compat\Eav;

use Magento\Eav\Model\ResourceModel\Helper;
use Magento\Framework\DB\Select;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;

/**
 * An entity is loaded with one UNION over the value tables of all types: numbers, dates and texts. MySQL mixes them in
 * one column, Postgres does not, so there the values are read as text. All other columns are read as they are, because
 * entities with store views sort by store_id and other modules can have columns of their own.
 */
class ReadValuesAsText
{
    /**
     * Read attribute values of all types as text, so that they fit into one UNION
     *
     * @param Helper $subject
     * @param array $selects Lists of selects by type
     * @return void
     */
    public function beforeGetLoadAttributesSelectGroups(Helper $subject, $selects): void
    {
        foreach (array_merge(...array_values($selects)) as $select) {
            $connection = $select->getConnection();
            if ($connection instanceof Postgres) {
                $this->castValue($select, $connection);
            }
        }
    }

    /**
     * Cast the value column of a select to text
     *
     * @param Select $select
     * @param Postgres $connection
     * @return void
     */
    private function castValue(Select $select, Postgres $connection): void
    {
        $from = $select->getPart(Select::FROM);
        $columns = [];
        foreach ($select->getPart(Select::COLUMNS) as $column) {
            [$table, $name] = $column;
            if ($name !== Select::SQL_WILDCARD) {
                $columns[] = $column;
                continue;
            }
            foreach (array_keys($connection->describeTable($from[$table]['tableName'])) as $described) {
                $columns[] = $described === 'value'
                    ? [$table, $connection->castToText($connection->quoteIdentifier([$table, $described])), $described]
                    : [$table, $described, null];
            }
        }
        $select->setPart(Select::COLUMNS, $columns);
    }
}
