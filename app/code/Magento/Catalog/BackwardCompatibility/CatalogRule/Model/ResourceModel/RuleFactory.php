<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CatalogRule\Model\ResourceModel;

use Magento\Catalog\Model\Product\Price\RulePriceInterfaceFactory;

/**
 * Preserve the existing price model constructor with or without the catalog rule resource.
 */
class RuleFactory extends RulePriceInterfaceFactory
{
}
