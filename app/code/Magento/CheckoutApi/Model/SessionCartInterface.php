<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CheckoutApi\Model;

/**
 * Session operations on the current cart.
 */
interface SessionCartInterface
{
    /**
     * Assign the cart's store.
     *
     * @param int $storeId
     * @return $this
     */
    public function setStoreId($storeId);
}
