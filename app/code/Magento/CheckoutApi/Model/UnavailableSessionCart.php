<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CheckoutApi\Model;

use Magento\Framework\Exception\LocalizedException;

/**
 * An unavailable cart cannot be linked to a store or to a guest token.
 */
class UnavailableSessionCart implements SessionCartInterface, SessionCartMaskInterface
{
    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function setStoreId($storeId)
    {
        throw new LocalizedException(__('Shopping carts are unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function load($modelId, $field = null)
    {
        throw new LocalizedException(__('Shopping carts are unavailable.'));
    }
}
