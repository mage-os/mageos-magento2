<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Product\Wishlist;

use Magento\Framework\Data\CollectionFactory;
use Magento\Wishlist\Controller\WishlistProviderInterface;

/**
 * Offer an empty list without creating a database record or touching the session.
 */
class EmptyWishlist implements WishlistInterface, WishlistProviderInterface
{
    /**
     * @param CollectionFactory $collections
     */
    public function __construct(private CollectionFactory $collections)
    {
    }

    /**
     * @inheritdoc
     */
    public function getWishlist($wishlistId = null)
    {
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function getItemCollection()
    {
        return $this->collections->create();
    }
}
