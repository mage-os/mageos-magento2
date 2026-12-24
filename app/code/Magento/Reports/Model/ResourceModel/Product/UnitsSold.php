<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Reports\Model\ResourceModel\Product;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Store\Model\Store;

/**
 * Units sold per product since a date, read from the daily Bestsellers report.
 *
 * The report skips bundle, configurable and grouped parents and counts their child items. Each parent therefore
 * gets the units of its children, so it can be ranked in the product grid as well.
 */
class UnitsSold
{
    public const PRODUCT_ID = 'product_id';
    public const UNITS_SOLD = 'units_sold';

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * Build a select with one row per product: its ID and the units sold since the given date
     *
     * @param string $fromDate Date in Y-m-d format, in the timezone the report uses
     * @return Select
     */
    public function getSelect(string $fromDate): Select
    {
        $connection = $this->resource->getConnection();
        $report = $this->resource->getTableName('sales_bestsellers_aggregated_daily');

        $items = $connection->select()
            ->from(
                ['report' => $report],
                [self::PRODUCT_ID => 'report.product_id', 'qty' => 'report.qty_ordered']
            )
            ->where('report.store_id = ?', Store::DEFAULT_STORE_ID)
            ->where('report.period >= ?', $fromDate)
            ->where('report.product_id IS NOT NULL');

        $parents = $connection->select()
            ->from(['report' => $report], [])
            ->joinInner(
                ['relation' => $this->resource->getTableName('catalog_product_relation')],
                'relation.child_id = report.product_id',
                [self::PRODUCT_ID => 'relation.parent_id', 'qty' => 'report.qty_ordered']
            )
            ->where('report.store_id = ?', Store::DEFAULT_STORE_ID)
            ->where('report.period >= ?', $fromDate);

        return $connection->select()
            ->from(
                ['sold' => $connection->select()->union([$items, $parents], Select::SQL_UNION_ALL)],
                [self::PRODUCT_ID => 'sold.product_id', self::UNITS_SOLD => new \Zend_Db_Expr('SUM(sold.qty)')]
            )
            ->group('sold.product_id');
    }

    /**
     * Get the units sold since the given date for each of the given products that sold at least one unit
     *
     * @param int[] $productIds
     * @param string $fromDate
     * @return array<int, float>
     */
    public function getUnitsSold(array $productIds, string $fromDate): array
    {
        if (!$productIds) {
            return [];
        }

        $select = $this->resource->getConnection()->select()
            ->from(['units' => $this->getSelect($fromDate)], [self::PRODUCT_ID, self::UNITS_SOLD])
            ->where('units.product_id IN (?)', array_map('intval', $productIds));

        return array_map('floatval', $this->resource->getConnection()->fetchPairs($select));
    }

    /**
     * Get the units of the best-selling item since the given date
     *
     * Only items the report counts are compared, so parents that add up their children don't raise the bar.
     *
     * @param string $fromDate
     * @return float
     */
    public function getTopUnitsSold(string $fromDate): float
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(
                ['report' => $this->resource->getTableName('sales_bestsellers_aggregated_daily')],
                [new \Zend_Db_Expr('SUM(report.qty_ordered) AS units')]
            )
            ->where('report.store_id = ?', Store::DEFAULT_STORE_ID)
            ->where('report.period >= ?', $fromDate)
            ->where('report.product_id IS NOT NULL')
            ->group('report.product_id')
            ->order('units ' . Select::SQL_DESC)
            ->limit(1);

        return (float)$connection->fetchOne($select);
    }
}
