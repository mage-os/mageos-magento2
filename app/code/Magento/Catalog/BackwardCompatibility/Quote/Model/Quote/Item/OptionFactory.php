<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Quote\Model\Quote\Item;

use Magento\Catalog\Model\Product\Configuration\Item\Option\StoredOptionInterfaceFactory;

/**
 * Keep the file option constructor compatible when the quote module is omitted.
 */
class OptionFactory extends StoredOptionInterfaceFactory
{
}
