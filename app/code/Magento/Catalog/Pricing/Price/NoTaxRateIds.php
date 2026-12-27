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
 * No rate can vary a cached price when tax calculation is absent.
 */
class NoTaxRateIds implements TaxRateIdsInterface
{
    /**
     * @inheritdoc
     */
    public function getRateIds(PriceBox $priceBox, Session $customerSession, $scopeId): array
    {
        return [];
    }
}
