<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Tax\Model;

use Magento\Catalog\Pricing\Price\TaxRateIdsInterface;
use Magento\Customer\Model\Session;
use Magento\Framework\DataObject;
use Magento\Framework\Pricing\Render\PriceBox;

/**
 * Vary product price cache entries by the rates applicable to the customer's addresses.
 */
class PriceTaxRateIds implements TaxRateIdsInterface
{
    /**
     * @param Calculation $calculation
     */
    public function __construct(private readonly Calculation $calculation)
    {
    }

    /**
     * @inheritdoc
     */
    public function getRateIds(PriceBox $priceBox, Session $customerSession, $scopeId): array
    {
        $billing = $customerSession->getDefaultTaxBillingAddress();
        $shipping = $customerSession->getDefaultTaxShippingAddress();
        if (empty($billing) && empty($shipping)) {
            return [];
        }

        $request = $this->calculation->getRateRequest(
            empty($shipping) ? $shipping : new DataObject($shipping),
            empty($billing) ? $billing : new DataObject($billing),
            $customerSession->getCustomerTaxClassId(),
            $scopeId,
            $customerSession->getCustomerId()
        );
        $request->setProductClassId($priceBox->getSaleableItem()->getTaxClassId());
        return $this->calculation->getResource()->getRateIds($request);
    }
}
