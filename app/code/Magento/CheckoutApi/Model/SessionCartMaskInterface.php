<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CheckoutApi\Model;

/**
 * Session operations on the guest cart identifier.
 */
interface SessionCartMaskInterface
{
    /**
     * Look up the public identifier of a guest cart.
     *
     * @param int|string $modelId
     * @param string|null $field
     * @return $this
     */
    public function load($modelId, $field = null);
}
