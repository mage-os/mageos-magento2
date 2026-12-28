<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Pricing\Price;

use Magento\Customer\Model\Session;
use Magento\Framework\Pricing\Render\PriceBox;

/**
 * Rates that affect a product price cache key.
 */
interface TaxRateIdsInterface
{
    /**
     * List the tax rates applied when displaying the product price.
     *
     * @param PriceBox $priceBox
     * @param Session $customerSession
     * @param int|string $scopeId
     * @return array
     */
    public function getRateIds(PriceBox $priceBox, Session $customerSession, $scopeId): array;
}
