<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Compat\Reports;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Reports\Model\ResourceModel\Helper;
use Morozov\PgCompat\DB\Adapter\PostgresAdapterInterface;

/**
 * Core ranks bestsellers and most viewed products with MySQL user variables (@pos := @pos + 1).
 * Postgres has no such variables; ROW_NUMBER() gives the same ranking.
 */
class RankWithWindowFunction
{
    private const PERIODS = ['year' => '%Y-01-01', 'month' => '%Y-%m-01'];

    /**
     * Rank the products of a report with a window function instead of session variables
     *
     * @param Helper $subject
     * @param callable $proceed
     * @param mixed $connection
     * @param mixed $type
     * @param mixed $column
     * @param mixed $mainTable
     * @param mixed $aggregationTable
     * @return mixed
     */
    public function aroundUpdateReportRatingPos(
        Helper $subject,
        callable $proceed,
        $connection,
        $type,
        $column,
        $mainTable,
        $aggregationTable
    ) {
        if (!$connection instanceof PostgresAdapterInterface) {
            return $proceed($connection, $type, $column, $mainTable, $aggregationTable);
        }
        $period = isset(self::PERIODS[$type])
            ? 'CAST(' . $connection->getDateFormatSql('t.period', self::PERIODS[$type]) . ' AS date)'
            : 't.period';
        $total = 'SUM(t.' . $connection->quoteIdentifier($column) . ')';
        $columns = [
            'period' => new \Zend_Db_Expr($period),
            'store_id' => 't.store_id',
            'product_id' => 't.product_id',
            'product_name' => new \Zend_Db_Expr('MAX(t.product_name)'),
            'product_price' => new \Zend_Db_Expr('MAX(t.product_price)'),
            $column => new \Zend_Db_Expr($total),
            'rating_pos' => new \Zend_Db_Expr(
                "ROW_NUMBER() OVER (PARTITION BY t.store_id, $period ORDER BY $total DESC, t.product_id)"
            ),
        ];
        $select = $connection->select()
            ->from(['t' => $mainTable], $columns)
            ->group(['t.store_id', new \Zend_Db_Expr($period), 't.product_id']);
        $connection->query($connection->insertFromSelect(
            $select,
            $aggregationTable,
            array_keys($columns),
            AdapterInterface::INSERT_ON_DUPLICATE
        ));
        return $subject;
    }
}
