<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Tax\Model\ResourceModel\Sales\Order\Tax;

use Magento\CheckoutApi\Model\OrderTaxCollectionInterfaceFactory;

/**
 * Preserve the existing constructor type of tax helpers and PDF totals.
 */
class CollectionFactory extends OrderTaxCollectionInterfaceFactory
{
}
