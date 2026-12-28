<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\Model\Product\Stock;

use Magento\Catalog\Model\Product\Stock\UnavailableStockState;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

/**
 * Check that a missing provider cannot approve quantities or suggest a purchase.
 */
class UnavailableStockStateTest extends TestCase
{
    public function testQuantityChecks(): void
    {
        $state = new UnavailableStockState();

        self::assertFalse($state->verifyStock(1));
        self::assertFalse($state->verifyNotification(1));
        self::assertFalse($state->checkQty(1, 1));
        $this->expectException(LocalizedException::class);
        $state->suggestQty(1, 1);
    }

    public function testQuoteValidation(): void
    {
        $this->expectException(LocalizedException::class);
        (new UnavailableStockState())->checkQuoteItemQty(1, 1, 1, 0);
    }
}
