<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Sales\Model\AdminOrder;

use Magento\Framework\Exception\LocalizedException;

/**
 * Wish list factories contributed by the optional wish list module.
 */
class WishlistProvider
{
    /**
     * @param array $factories
     */
    public function __construct(private readonly array $factories = [])
    {
    }

    /**
     * Check both factories before offering to move order items.
     *
     * @return bool
     */
    public function isAvailable(): bool
    {
        return isset($this->factories['wishlist'], $this->factories['item']);
    }

    /**
     * Create a wish list model to load for the current customer.
     *
     * @return object
     * @throws LocalizedException
     */
    public function createWishlist(): object
    {
        return $this->create('wishlist');
    }

    /**
     * Create a wish list item to load by ID.
     *
     * @return object
     * @throws LocalizedException
     */
    public function createItem(): object
    {
        return $this->create('item');
    }

    /**
     * Reject stale sidebar requests if the module is disabled.
     *
     * @param string $key
     * @return object
     * @throws LocalizedException
     */
    private function create(string $key): object
    {
        if (!$this->isAvailable()) {
            throw new LocalizedException(__('We can\'t find this wish list.'));
        }

        return $this->factories[$key]->create();
    }
}
