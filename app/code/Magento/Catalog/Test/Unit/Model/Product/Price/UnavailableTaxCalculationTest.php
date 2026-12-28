<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\Model\Product\Price;

use Magento\Catalog\Model\Product\Price\UnavailableTaxCalculation;
use Magento\Catalog\Pricing\Price\NoTaxRateIds;
use Magento\Customer\Model\Session;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Pricing\Render\PriceBox;
use Magento\Tax\Api\Data\QuoteDetailsInterface;
use PHPUnit\Framework\TestCase;

/**
 * Check price display and calculation behavior on a catalog without a tax provider.
 */
class UnavailableTaxCalculationTest extends TestCase
{
    public function testNoTaxCacheKeySuffix(): void
    {
        $rates = new NoTaxRateIds();
        self::assertSame(
            [],
            $rates->getRateIds($this->createStub(PriceBox::class), $this->createStub(Session::class), 1)
        );
    }

    public function testCannotCalculateOrderTax(): void
    {
        $details = $this->createStub(QuoteDetailsInterface::class);
        $this->expectException(LocalizedException::class);
        (new UnavailableTaxCalculation())->calculateTax($details);
    }

    public function testCannotCalculateProductTax(): void
    {
        $this->expectException(LocalizedException::class);
        (new UnavailableTaxCalculation())->getCalculatedRate(2);
    }

    public function testCannotCalculateDefaultTax(): void
    {
        $this->expectException(LocalizedException::class);
        (new UnavailableTaxCalculation())->getDefaultCalculatedRate(2);
    }
}
