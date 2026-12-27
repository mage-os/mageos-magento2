<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Product\Stock;

use Magento\CatalogInventory\Api\StockStateInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * Prevent cart quantity validation from succeeding without a stock provider.
 */
class UnavailableStockState implements StockStateInterface
{
    /**
     * @inheritdoc
     */
    public function verifyStock($productId, $scopeId = null)
    {
        return false;
    }

    /**
     * @inheritdoc
     */
    public function verifyNotification($productId, $scopeId = null)
    {
        return false;
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function checkQuoteItemQty($productId, $itemQty, $qtyToCheck, $origQty, $scopeId = null)
    {
        throw new LocalizedException(__('Inventory management is unavailable.'));
    }

    /**
     * @inheritdoc
     */
    public function checkQty($productId, $qty, $scopeId = null)
    {
        return false;
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function suggestQty($productId, $qty, $scopeId = null)
    {
        throw new LocalizedException(__('Inventory management is unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function getStockQty($productId, $scopeId = null)
    {
        throw new LocalizedException(__('Inventory management is unavailable.'));
    }
}
