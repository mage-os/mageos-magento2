<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Quote\Model\Quote\Address;

/**
 * Do not offer a shipping method when no rate collector is installed.
 */
class NoShippingRates implements RateCollectorInterface
{
    /**
     * @inheritdoc
     */
    public function collectRates(RateRequest $request)
    {
        return $this;
    }

    /**
     * No carrier returned a rate.
     *
     * @return null
     */
    public function getResult()
    {
        return null;
    }
}
