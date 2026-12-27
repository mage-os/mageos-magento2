<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Product\Price;

use Magento\Framework\Exception\LocalizedException;
use Magento\Tax\Api\Data\QuoteDetailsInterface;
use Magento\Tax\Api\TaxCalculationInterface;

/**
 * Do not substitute a zero tax rate when an installation has no tax engine.
 */
class UnavailableTaxCalculation implements TaxCalculationInterface
{
    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function calculateTax(QuoteDetailsInterface $quoteDetails, $storeId = null, $round = true)
    {
        throw new LocalizedException(__('Tax calculation is unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function getDefaultCalculatedRate($productTaxClassID, $customerId = null, $storeId = null)
    {
        throw new LocalizedException(__('Tax calculation is unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function getCalculatedRate($productTaxClassID, $customerId = null, $storeId = null)
    {
        throw new LocalizedException(__('Tax calculation is unavailable.'));
    }
}
