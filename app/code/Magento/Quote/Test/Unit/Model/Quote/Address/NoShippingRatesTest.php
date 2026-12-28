<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Quote\Test\Unit\Model\Quote\Address;

use Magento\Quote\Model\Quote\Address\NoShippingRates;
use Magento\Quote\Model\Quote\Address\RateRequest;
use PHPUnit\Framework\TestCase;

/**
 * An unavailable collector must not turn into free shipping.
 */
class NoShippingRatesTest extends TestCase
{
    public function testNoRatesAvailable(): void
    {
        $collector = new NoShippingRates();
        self::assertNull($collector->collectRates($this->createStub(RateRequest::class))->getResult());
    }
}
