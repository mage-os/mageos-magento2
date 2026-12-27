<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Product\Stock;

use Magento\Framework\Exception\LocalizedException;

/**
 * Refuse to filter on missing inventory instead of returning products as available.
 */
class UnavailableStockStatus implements StockStatusResourceInterface
{
    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function addStockDataToCollection($collection, $isFilterInStock)
    {
        throw new LocalizedException(__('Inventory management is unavailable.'));
    }
}
