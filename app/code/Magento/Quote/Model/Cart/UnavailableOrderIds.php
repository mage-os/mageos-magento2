<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Quote\Model\Cart;

use Magento\Framework\Exception\LocalizedException;

/**
 * A cart-only installation cannot allocate or verify order IDs.
 */
class UnavailableOrderIds implements OrderIdCheckerInterface
{
    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function isIncrementIdUsed($orderIncrementId): bool
    {
        throw new LocalizedException(__('Order placement is unavailable.'));
    }
}
