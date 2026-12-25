<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Compat\Catalog;

use Magento\ConfigurableProduct\Model\ResourceModel\Product\Type\Configurable\Product\Collection;
use Magento\Framework\DB\Select;
use Morozov\PgCompat\DB\Adapter\PostgresAdapterInterface;

/**
 * CatalogRuleConfigurable::beforeLoad adds catalog_rule_price during load(), after
 * CollectionPostProcessor plugins have already run. This plugin is sortOrder 100 on
 * the same Child Collection so it wraps after that join exists.
 */
class GroupedSelectAggregatePlugin
{
    /**
     * @param GroupedColumnAggregator $aggregator
     */
    public function __construct(private readonly GroupedColumnAggregator $aggregator)
    {
    }

    /**
     * Aggregate the ungrouped columns of a grouped collection
     *
     * @param Collection $subject
     * @param mixed $printQuery
     * @param mixed $logQuery
     * @return array
     */
    public function beforeLoad(Collection $subject, $printQuery = false, $logQuery = false): array
    {
        $select = $subject->getSelect();
        if ($subject->getConnection() instanceof PostgresAdapterInterface && $select->getPart(Select::GROUP)) {
            $select->setPart(Select::COLUMNS, $this->aggregator->wrap($select->getPart(Select::COLUMNS)));
        }
        return [$printQuery, $logQuery];
    }
}
