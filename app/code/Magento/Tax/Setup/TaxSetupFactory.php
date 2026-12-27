<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Tax\Setup;

/**
 * Keep the original setup factory available for both product-only and sales installations.
 */
class TaxSetupFactory extends ProductTaxSetupFactory
{
}
