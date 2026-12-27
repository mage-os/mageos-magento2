<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Product\Stock;

use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Api\Data\StockStatusInterface;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\CatalogInventory\Model\Spi\StockRegistryProviderInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * Do not assume stock availability or accept inventory writes without an inventory provider.
 */
class UnavailableStockRegistry implements StockRegistryInterface, StockRegistryProviderInterface
{
    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function getStock($scopeId = null)
    {
        throw new LocalizedException(__('Inventory management is unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function getStockItem($productId, $scopeId = null)
    {
        throw new LocalizedException(__('Inventory management is unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function getStockItemBySku($productSku, $scopeId = null)
    {
        throw new LocalizedException(__('Inventory management is unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function getStockStatus($productId, $scopeId = null)
    {
        throw new LocalizedException(__('Inventory management is unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function getStockStatusBySku($productSku, $scopeId = null)
    {
        throw new LocalizedException(__('Inventory management is unavailable.'));
    }

    /**
     * @inheritdoc
     */
    public function getProductStockStatus($productId, $scopeId = null)
    {
        return StockStatusInterface::STATUS_OUT_OF_STOCK;
    }

    /**
     * @inheritdoc
     */
    public function getProductStockStatusBySku($productSku, $scopeId = null)
    {
        return StockStatusInterface::STATUS_OUT_OF_STOCK;
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function getLowStockItems($scopeId, $qty, $currentPage = 1, $pageSize = 0)
    {
        throw new LocalizedException(__('Inventory management is unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function updateStockItemBySku($productSku, StockItemInterface $stockItem)
    {
        throw new LocalizedException(__('Inventory management is unavailable.'));
    }
}
