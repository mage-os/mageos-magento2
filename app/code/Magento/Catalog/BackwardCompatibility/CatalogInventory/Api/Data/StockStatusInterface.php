<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
namespace Magento\CatalogInventory\Api\Data;

use Magento\Framework\Api\ExtensibleDataInterface;

/**
 * Interface StockStatusInterface
 * @api
 * @since 100.0.2
 *
 * @deprecated 100.3.0 Replaced with Multi Source Inventory
 * @see https://developer.adobe.com/commerce/webapi/rest/inventory/index.html
 * @link https://developer.adobe.com/commerce/webapi/rest/inventory/inventory-api-reference.html
 */
interface StockStatusInterface extends ExtensibleDataInterface
{
    /**#@+
     * Stock Status values.
     */
    public const STATUS_OUT_OF_STOCK = 0;

    public const STATUS_IN_STOCK = 1;
    /**#@-*/

    /**#@+
     * Stock status object data keys
     */
    public const PRODUCT_ID = 'product_id';
    public const STOCK_ID = 'stock_id';
    public const QTY = 'qty';
    public const STOCK_STATUS = 'stock_status';
    public const STOCK_ITEM = 'stock_item';

    /**#@-*/

    /**
     * Get the product ID.
     *
     * @return int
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
     * Get the stock ID.
     *
     * @return int
     */
    public function getStockId();

    /**
     * Set the stock ID.
     *
     * @param int $stockId
     * @return $this
     */
    public function setStockId($stockId);

    /**
     * Get the stock quantity.
     *
     * @return int
     */
    public function getQty();

    /**
     * Set the stock quantity.
     *
     * @param int $qty
     * @return $this
     */
    public function setQty($qty);

    /**
     * Get the stock status.
     *
     * @return int
     */
    public function getStockStatus();

    /**
     * Set the stock status.
     *
     * @param int $stockStatus
     * @return $this
     */
    public function setStockStatus($stockStatus);

    /**
     * Get the stock item associated with the product.
     *
     * @return \Magento\CatalogInventory\Api\Data\StockItemInterface
     */
    public function getStockItem();

    /**
     * Retrieve existing extension attributes object or create a new one.
     *
     * @return \Magento\CatalogInventory\Api\Data\StockStatusExtensionInterface|null
     */
    public function getExtensionAttributes();

    /**
     * Set an extension attributes object.
     *
     * @param \Magento\CatalogInventory\Api\Data\StockStatusExtensionInterface $extensionAttributes
     * @return $this
     */
    public function setExtensionAttributes(
        \Magento\CatalogInventory\Api\Data\StockStatusExtensionInterface $extensionAttributes
    );
}
