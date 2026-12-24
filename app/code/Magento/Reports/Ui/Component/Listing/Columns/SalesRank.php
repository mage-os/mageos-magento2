<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Reports\Ui\Component\Listing\Columns;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\DB\Select;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Reports\Model\ResourceModel\Product\UnitsSold;
use Magento\Ui\Component\Listing\Columns\Column;
use Magento\Ui\DataProvider\AbstractDataProvider;

/**
 * Grade the products in the Admin product grid from A to F by units sold in a recent period.
 *
 * A product's grade depends on its units sold relative to the best-selling item in the same period.
 */
class SalesRank extends Column
{
    public const XML_PATH_PERIOD = 'reports/product_grid/sales_rank_period';

    /**
     * Default grades: the minimum share of the best seller's units, and the grid severity style.
     */
    private const DEFAULT_GRADES = [
        'A' => ['min_share' => 90, 'severity' => 'notice'],
        'B' => ['min_share' => 75, 'severity' => 'notice'],
        'C' => ['min_share' => 60, 'severity' => 'minor'],
        'D' => ['min_share' => 45, 'severity' => 'minor'],
        'E' => ['min_share' => 30, 'severity' => 'critical'],
        'F' => ['min_share' => 0, 'severity' => 'critical'],
    ];

    private const SORT_ALIAS = 'sales_rank';

    /**
     * @var array<string, array{min_share: int, severity: string}>
     */
    private array $grades;

    /**
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param UnitsSold $unitsSold
     * @param ScopeConfigInterface $scopeConfig
     * @param TimezoneInterface $timezone
     * @param array $components
     * @param array $data
     * @param array $grades Grade label => ['min_share' => percent of the best seller, 'severity' => grid style]
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly UnitsSold $unitsSold,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly TimezoneInterface $timezone,
        array $components = [],
        array $data = [],
        array $grades = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
        $grades = $grades ?: self::DEFAULT_GRADES;
        uasort($grades, static fn (array $a, array $b): int => $b['min_share'] <=> $a['min_share']);
        $this->grades = $grades;
    }

    /**
     * @inheritdoc
     */
    public function prepareDataSource(array $dataSource): array
    {
        if (empty($dataSource['data']['items'])) {
            return $dataSource;
        }

        $fromDate = $this->getFromDate();
        $unitsSold = $this->unitsSold->getUnitsSold(
            array_map('intval', array_column($dataSource['data']['items'], 'entity_id')),
            $fromDate
        );
        $topUnits = $unitsSold ? $this->unitsSold->getTopUnitsSold($fromDate) : 0.0;

        foreach ($dataSource['data']['items'] as &$item) {
            $units = $unitsSold[(int)$item['entity_id']] ?? 0.0;
            $item[$this->getName()] = $units > 0 && $topUnits > 0
                ? $this->getRank($units, $topUnits)
                : null;
        }

        return $dataSource;
    }

    /**
     * @inheritdoc
     */
    public function prepare()
    {
        $config = (array)$this->getData('config');
        $config['label'] = __('Sales Rank (%1 days)', $this->getPeriodDays());
        $this->setData('config', $config);

        parent::prepare();
    }

    /**
     * Sort by units sold, which orders the grades as well; ascending lists grade A first
     *
     * @return void
     */
    protected function applySorting()
    {
        $sorting = $this->getContext()->getRequestParam('sorting');
        $direction = strtoupper((string)($sorting['direction'] ?? ''));
        if (($sorting['field'] ?? null) !== $this->getName()
            || !in_array($direction, [Select::SQL_ASC, Select::SQL_DESC], true)
            || $this->getData('config/sortable') === false
        ) {
            return;
        }

        $dataProvider = $this->getContext()->getDataProvider();
        $collection = $dataProvider instanceof AbstractDataProvider ? $dataProvider->getCollection() : null;
        if (!$collection instanceof AbstractDb) {
            return;
        }

        $select = $collection->getSelect();
        if (!array_key_exists(self::SORT_ALIAS, $select->getPart(Select::FROM))) {
            $select->joinLeft(
                [self::SORT_ALIAS => $this->unitsSold->getSelect($this->getFromDate())],
                self::SORT_ALIAS . '.' . UnitsSold::PRODUCT_ID . ' = e.entity_id',
                []
            );
        }
        $select->order(new \Zend_Db_Expr(
            'COALESCE(' . self::SORT_ALIAS . '.' . UnitsSold::UNITS_SOLD . ', 0) '
            . ($direction === Select::SQL_ASC ? Select::SQL_DESC : Select::SQL_ASC)
        ));
        $select->order('e.entity_id ' . Select::SQL_ASC);
    }

    /**
     * Build the cell data for a product
     *
     * @param float $units
     * @param float $topUnits
     * @return array{grade: string, severity: string, units: float, share: int}
     */
    private function getRank(float $units, float $topUnits): array
    {
        $share = (int)min(100, floor($units * 100 / $topUnits));
        $grade = array_key_last($this->grades);
        foreach ($this->grades as $label => $definition) {
            if ($share >= $definition['min_share']) {
                $grade = $label;
                break;
            }
        }

        return [
            'grade' => (string)$grade,
            'severity' => $this->grades[$grade]['severity'],
            'units' => $units,
            'share' => $share,
        ];
    }

    /**
     * Get the first day of the period in the Admin timezone, which the Bestsellers report uses as well
     *
     * @return string
     */
    private function getFromDate(): string
    {
        return $this->timezone->date()
            ->modify('-' . ($this->getPeriodDays() - 1) . ' days')
            ->format('Y-m-d');
    }

    /**
     * Get the number of days the ranking covers, including today
     *
     * @return int
     */
    private function getPeriodDays(): int
    {
        return max(1, (int)$this->scopeConfig->getValue(self::XML_PATH_PERIOD));
    }
}
