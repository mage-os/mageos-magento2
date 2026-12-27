<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Product\Wishlist;

use Magento\Catalog\Model\Product\Configuration\Item\ItemInterface as ConfigurationItem;

/**
 * Distinguish a wish list item from a cart item when building product links.
 */
interface ItemInterface extends ConfigurationItem
{
    /**
     * Retrieve the original buy request for this wish list item.
     *
     * @return \Magento\Framework\DataObject
     */
    public function getBuyRequest();
}
