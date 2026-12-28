<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Product\Stock;

use Magento\Catalog\Model\ResourceModel\Product\Collection;

/**
 * Apply inventory data to a product collection.
 */
interface StockStatusResourceInterface
{
    /**
     * Join stock data, optionally restricting results to products that are in stock.
     *
     * @param Collection $collection
     * @param bool $isFilterInStock
     * @return Collection
     */
    public function addStockDataToCollection($collection, $isFilterInStock);
}
