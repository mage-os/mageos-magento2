<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
namespace Magento\CatalogInventory\Api\Data;

use Magento\Framework\Api\ExtensibleDataInterface;

/**
 * Interface StockItem
 * @api
 * @since 100.0.2
 *
 * @deprecated 100.3.0 Replaced with Multi Source Inventory
 * @see https://developer.adobe.com/commerce/webapi/rest/inventory/index.html
 * @link https://developer.adobe.com/commerce/webapi/rest/inventory/inventory-api-reference.html
 */
interface StockItemInterface extends ExtensibleDataInterface
{
    public const BACKORDERS_NO = 0;

    public const ITEM_ID = 'item_id';
    public const PRODUCT_ID = 'product_id';
    public const STOCK_ID = 'stock_id';
    public const QTY = 'qty';
    public const IS_QTY_DECIMAL = 'is_qty_decimal';
    public const SHOW_DEFAULT_NOTIFICATION_MESSAGE = 'show_default_notification_message';

    public const USE_CONFIG_MIN_QTY = 'use_config_min_qty';
    public const MIN_QTY = 'min_qty';

    public const USE_CONFIG_MIN_SALE_QTY = 'use_config_min_sale_qty';
    public const MIN_SALE_QTY = 'min_sale_qty';

    public const USE_CONFIG_MAX_SALE_QTY = 'use_config_max_sale_qty';
    public const MAX_SALE_QTY = 'max_sale_qty';

    public const USE_CONFIG_BACKORDERS = 'use_config_backorders';
    public const BACKORDERS = 'backorders';

    public const USE_CONFIG_NOTIFY_STOCK_QTY = 'use_config_notify_stock_qty';
    public const NOTIFY_STOCK_QTY = 'notify_stock_qty';

    public const USE_CONFIG_QTY_INCREMENTS = 'use_config_qty_increments';
    public const QTY_INCREMENTS = 'qty_increments';

    public const USE_CONFIG_ENABLE_QTY_INC = 'use_config_enable_qty_inc';
    public const ENABLE_QTY_INCREMENTS = 'enable_qty_increments';

    public const USE_CONFIG_MANAGE_STOCK = 'use_config_manage_stock';
    public const MANAGE_STOCK = 'manage_stock';

    public const IS_IN_STOCK = 'is_in_stock';
    public const LOW_STOCK_DATE = 'low_stock_date';
    public const IS_DECIMAL_DIVIDED = 'is_decimal_divided';
    public const STOCK_STATUS_CHANGED_AUTO = 'stock_status_changed_auto';

    public const STORE_ID = 'store_id';
    public const CUSTOMER_GROUP_ID = 'customer_group_id';

    /**
     * Get the stock item ID.
     *
     * @return int|null
     */
    public function getItemId();

    /**
     * Set the stock item ID.
     *
     * @param int $itemId
     * @return $this
     */
    public function setItemId($itemId);

    /**
     * Get the product ID.
     *
     * @return int|null
     */
    public function getProductId();

    /**
     * Set the product ID.
     *
     * @param int $productId
     * @return $this
     */
    public function setProductId($productId);

    /**
     * Retrieve stock identifier
     *
     * @return int|null
     */
    public function getStockId();

    /**
     * Set stock identifier
     *
     * @param int $stockId
     * @return $this
     */
    public function setStockId($stockId);

    /**
     * Get the stock quantity.
     *
     * @return float
     */
    public function getQty();

    /**
     * Set the stock quantity.
     *
     * @param float $qty
     * @return $this
     */
    public function setQty($qty);

    /**
     * Retrieve Stock Availability
     *
     * @return bool|int
     */
    public function getIsInStock();

    /**
     * Set Stock Availability
     *
     * @param bool|int $isInStock
     * @return $this
     */
    public function setIsInStock($isInStock);

    /**
     * Check whether the quantity can be fractional.
     *
     * @return bool
     * @SuppressWarnings(PHPMD.BooleanGetMethodName)
     */
    public function getIsQtyDecimal();

    /**
     * Set whether the quantity can be fractional.
     *
     * @param bool $isQtyDecimal
     * @return $this
     */
    public function setIsQtyDecimal($isQtyDecimal);

    /**
     * Check whether to show the default notification.
     *
     * @return bool
     * @SuppressWarnings(PHPMD.BooleanGetMethodName)
     */
    public function getShowDefaultNotificationMessage();

    /**
     * Check whether to use the configured out-of-stock threshold.
     *
     * @return bool
     * @SuppressWarnings(PHPMD.BooleanGetMethodName)
     */
    public function getUseConfigMinQty();

    /**
     * Set whether to use the configured out-of-stock threshold.
     *
     * @param bool $useConfigMinQty
     * @return $this
     */
    public function setUseConfigMinQty($useConfigMinQty);

    /**
     * Retrieve minimal quantity available for item status in stock
     *
     * @return float
     */
    public function getMinQty();

    /**
     * Set minimal quantity available for item status in stock
     *
     * @param float $minQty
     * @return $this
     */
    public function setMinQty($minQty);

    /**
     * Check whether to use the configured minimum sale quantity.
     *
     * @return int
     */
    public function getUseConfigMinSaleQty();

    /**
     * Set whether to use the configured minimum sale quantity.
     *
     * @param int $useConfigMinSaleQty
     * @return $this
     */
    public function setUseConfigMinSaleQty($useConfigMinSaleQty);

    /**
     * Retrieve Minimum Qty Allowed in Shopping Cart or NULL when there is no limitation
     *
     * @return float
     */
    public function getMinSaleQty();

    /**
     * Set Minimum Qty Allowed in Shopping Cart or NULL when there is no limitation
     *
     * @param float $minSaleQty
     * @return $this
     */
    public function setMinSaleQty($minSaleQty);

    /**
     * Check whether to use the configured maximum sale quantity.
     *
     * @return bool
     * @SuppressWarnings(PHPMD.BooleanGetMethodName)
     */
    public function getUseConfigMaxSaleQty();

    /**
     * Set whether to use the configured maximum sale quantity.
     *
     * @param bool $useConfigMaxSaleQty
     * @return $this
     */
    public function setUseConfigMaxSaleQty($useConfigMaxSaleQty);

    /**
     * Retrieve Maximum Qty Allowed in Shopping Cart data wrapper
     *
     * @return float
     */
    public function getMaxSaleQty();

    /**
     * Set Maximum Qty Allowed in Shopping Cart data wrapper
     *
     * @param float $maxSaleQty
     * @return $this
     */
    public function setMaxSaleQty($maxSaleQty);

    /**
     * Check whether to use the configured backorder policy.
     *
     * @return bool
     * @SuppressWarnings(PHPMD.BooleanGetMethodName)
     */
    public function getUseConfigBackorders();

    /**
     * Set whether to use the configured backorder policy.
     *
     * @param bool $useConfigBackorders
     * @return $this
     */
    public function setUseConfigBackorders($useConfigBackorders);

    /**
     * Retrieve backorders status
     *
     * @return int
     */
    public function getBackorders();

    /**
     * Set backOrders status
     *
     * @param int $backOrders
     * @return $this
     */
    public function setBackorders($backOrders);

    /**
     * Check whether to use the configured low-stock notification threshold.
     *
     * @return bool
     * @SuppressWarnings(PHPMD.BooleanGetMethodName)
     */
    public function getUseConfigNotifyStockQty();

    /**
     * Set whether to use the configured low-stock notification threshold.
     *
     * @param bool $useConfigNotifyStockQty
     * @return $this
     */
    public function setUseConfigNotifyStockQty($useConfigNotifyStockQty);

    /**
     * Retrieve Notify for Quantity Below data wrapper
     *
     * @return float
     */
    public function getNotifyStockQty();

    /**
     * Set Notify for Quantity Below data wrapper
     *
     * @param float $notifyStockQty
     * @return $this
     */
    public function setNotifyStockQty($notifyStockQty);

    /**
     * Check whether to use the configured quantity increment.
     *
     * @return bool
     * @SuppressWarnings(PHPMD.BooleanGetMethodName)
     */
    public function getUseConfigQtyIncrements();

    /**
     * Set whether to use the configured quantity increment.
     *
     * @param bool $useConfigQtyIncrements
     * @return $this
     */
    public function setUseConfigQtyIncrements($useConfigQtyIncrements);

    /**
     * Retrieve Quantity Increments data wrapper
     *
     * @return float|false
     */
    public function getQtyIncrements();

    /**
     * Set Quantity Increments data wrapper
     *
     * @param float $qtyIncrements
     * @return $this
     */
    public function setQtyIncrements($qtyIncrements);

    /**
     * Check whether to use the configured quantity increment setting.
     *
     * @return bool
     * @SuppressWarnings(PHPMD.BooleanGetMethodName)
     */
    public function getUseConfigEnableQtyInc();

    /**
     * Set whether to use the configured quantity increment setting.
     *
     * @param bool $useConfigEnableQtyInc
     * @return $this
     */
    public function setUseConfigEnableQtyInc($useConfigEnableQtyInc);

    /**
     * Retrieve whether Quantity Increments is enabled
     *
     * @return bool
     * @SuppressWarnings(PHPMD.BooleanGetMethodName)
     */
    public function getEnableQtyIncrements();

    /**
     * Set whether Quantity Increments is enabled
     *
     * @param bool $enableQtyIncrements
     * @return $this
     */
    public function setEnableQtyIncrements($enableQtyIncrements);

    /**
     * Check whether to use the configured stock management setting.
     *
     * @return bool
     * @SuppressWarnings(PHPMD.BooleanGetMethodName)
     */
    public function getUseConfigManageStock();

    /**
     * Set whether to use the configured stock management setting.
     *
     * @param bool $useConfigManageStock
     * @return $this
     */
    public function setUseConfigManageStock($useConfigManageStock);

    /**
     * Retrieve can Manage Stock
     *
     * @return bool
     * @SuppressWarnings(PHPMD.BooleanGetMethodName)
     */
    public function getManageStock();

    /**
     * Set whether inventory is tracked for the product.
     *
     * @param bool $manageStock
     * @return $this
     */
    public function setManageStock($manageStock);

    /**
     * Get the date the stock fell below the notification threshold.
     *
     * @return string
     */
    public function getLowStockDate();

    /**
     * Set the date the stock fell below the notification threshold.
     *
     * @param string $lowStockDate
     * @return $this
     */
    public function setLowStockDate($lowStockDate);

    /**
     * Check whether fractional quantities can be shipped separately.
     *
     * @return bool
     * @SuppressWarnings(PHPMD.BooleanGetMethodName)
     */
    public function getIsDecimalDivided();

    /**
     * Set whether fractional quantities can be shipped separately.
     *
     * @param bool $isDecimalDivided
     * @return $this
     */
    public function setIsDecimalDivided($isDecimalDivided);

    /**
     * Check whether the stock status changed automatically.
     *
     * @return int
     */
    public function getStockStatusChangedAuto();

    /**
     * Set whether the stock status changed automatically.
     *
     * @param int $stockStatusChangedAuto
     * @return $this
     */
    public function setStockStatusChangedAuto($stockStatusChangedAuto);

    /**
     * Retrieve existing extension attributes object or create a new one.
     *
     * @return \Magento\CatalogInventory\Api\Data\StockItemExtensionInterface|null
     */
    public function getExtensionAttributes();

    /**
     * Set an extension attributes object.
     *
     * @param \Magento\CatalogInventory\Api\Data\StockItemExtensionInterface $extensionAttributes
     * @return $this
     */
    public function setExtensionAttributes(
        \Magento\CatalogInventory\Api\Data\StockItemExtensionInterface $extensionAttributes
    );
}
