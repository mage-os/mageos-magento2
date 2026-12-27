<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
namespace Magento\Checkout\Model\ResourceModel;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Module\Manager;

/**
 * Resource model for Checkout Cart
 *
 * @author      Magento Core Team <core@magentocommerce.com>
 */
class Cart extends \Magento\Framework\Model\ResourceModel\Db\AbstractDb
{
    /**
     * @var Manager
     */
    private readonly Manager $moduleManager;

    /**
     * @param \Magento\Framework\Model\ResourceModel\Db\Context $context
     * @param string|null $connectionName
     * @param Manager|null $moduleManager
     */
    public function __construct(
        \Magento\Framework\Model\ResourceModel\Db\Context $context,
        $connectionName = null,
        ?Manager $moduleManager = null
    ) {
        $this->moduleManager = $moduleManager ?? ObjectManager::getInstance()->get(Manager::class);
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
        if (!$this->moduleManager->isEnabled('Magento_Quote')) {
            return;
        }
        $this->_init('quote', 'entity_id');
    }

    /**
     * Fetch items summary
     *
     * @param int $quoteId
     * @return array
     */
    public function fetchItemsSummary($quoteId)
    {
        if (!$this->moduleManager->isEnabled('Magento_Quote')) {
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
        if (!$this->moduleManager->isEnabled('Magento_Quote')) {
            return [];
        }
        $connection = $this->getConnection();
        $items = $this->getTable('quote_item');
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
        if (!$this->moduleManager->isEnabled('Magento_Quote')) {
            return $this;
        }
        $connection = $this->getConnection();
        $exclusionSelect = $connection->select()->from(
            $this->getTable('quote_item'),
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
