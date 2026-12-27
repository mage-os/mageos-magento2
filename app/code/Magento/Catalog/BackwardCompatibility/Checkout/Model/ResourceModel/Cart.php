<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
namespace Magento\Checkout\Model\ResourceModel;

/**
 * Resource model for Checkout Cart
 *
 * @author      Magento Core Team <core@magentocommerce.com>
 */
class Cart extends \Magento\Framework\Model\ResourceModel\Db\AbstractDb
{
    /**
     * The quote provider supplies the table names when its storage is available.
     *
     * @param \Magento\Framework\Model\ResourceModel\Db\Context $context
     * @param string|null $connectionName
     * @param array $quoteTables
     */
    public function __construct(
        \Magento\Framework\Model\ResourceModel\Db\Context $context,
        $connectionName = null,
        private readonly array $quoteTables = []
    ) {
        parent::__construct($context, $connectionName);
    }

    /**
     * Model initialization
     *
     * @return void
     * @codeCoverageIgnore
     */
    protected function _construct()
    {
        if (isset($this->quoteTables['cart'])) {
            $this->_init($this->quoteTables['cart'], 'entity_id');
        }
    }

    /**
     * Fetch items summary
     *
     * @param int $quoteId
     * @return array
     */
    public function fetchItemsSummary($quoteId)
    {
        if (!isset($this->quoteTables['cart'])) {
            return ['items_qty' => 0, 'items_count' => 0];
        }
        $connection = $this->getConnection();
        $select = $connection->select()->from(
            ['q' => $this->getMainTable()],
            ['items_qty', 'items_count']
        )->where(
            'q.entity_id = :quote_id'
        );

        $result = $connection->fetchRow($select, [':quote_id' => $quoteId]);
        return $result ? $result : ['items_qty' => 0, 'items_count' => 0];
    }

    /**
     * Fetch items
     *
     * @param int $quoteId
     * @return array
     */
    public function fetchItems($quoteId)
    {
        if (!isset($this->quoteTables['item'])) {
            return [];
        }
        $connection = $this->getConnection();
        $items = $this->getTable($this->quoteTables['item']);
        $select = $connection->select()->from(
            ['qi' => $items],
            ['id' => 'item_id', 'product_id']
        )->joinLeft(
            ['parent_item' => $items],
            'parent_item.item_id = qi.parent_item_id AND parent_item.quote_id = qi.quote_id',
            ['super_product_id' => 'product_id']
        )->columns(['qty', 'created_at'], 'qi')->where(
            'qi.quote_id = :quote_id'
        );

        return $connection->fetchAll($select, [':quote_id' => $quoteId]);
    }

    /**
     * Make collection not to load products that are in specified quote
     *
     * @param \Magento\Catalog\Model\ResourceModel\Product\Collection $collection
     * @param int $quoteId
     * @return $this
     */
    public function addExcludeProductFilter($collection, $quoteId)
    {
        if (!isset($this->quoteTables['item'])) {
            return $this;
        }
        $connection = $this->getConnection();
        $exclusionSelect = $connection->select()->from(
            $this->getTable($this->quoteTables['item']),
            ['product_id']
        )->where(
            'quote_id = ?',
            $quoteId
        );
        $condition = $connection->prepareSqlCondition('e.entity_id', ['nin' => $exclusionSelect]);
        $collection->getSelect()->where($condition);
        return $this;
    }
}
