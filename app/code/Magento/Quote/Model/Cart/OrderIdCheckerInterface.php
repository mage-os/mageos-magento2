<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Quote\Model\Cart;

/**
 * Check a reservation against existing order IDs.
 */
interface OrderIdCheckerInterface
{
    /**
     * Check whether an order already uses the proposed increment ID.
     *
     * @param string|int $orderIncrementId
     * @return bool
     */
    public function isIncrementIdUsed($orderIncrementId): bool;
}
