<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Product\Wishlist;

/**
 * Read access used when rendering catalog links.
 */
interface WishlistInterface
{
    /**
     * Retrieve the customer’s wish list items.
     *
     * @return \Magento\Framework\Data\Collection
     */
    public function getItemCollection();
}
