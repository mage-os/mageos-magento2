<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CatalogInventory\Model\ResourceModel\Stock;

use Magento\Catalog\Model\Product\Stock\StockStatusResourceInterfaceFactory;

/**
 * Preserve the stock helper constructor when the inventory resource is supplied by another module.
 */
class StatusFactory extends StockStatusResourceInterfaceFactory
{
}
