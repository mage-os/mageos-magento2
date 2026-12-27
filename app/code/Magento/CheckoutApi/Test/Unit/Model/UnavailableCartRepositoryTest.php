<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CheckoutApi\Test\Unit\Model;

use Magento\CheckoutApi\Model\UnavailableCartRepository;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\Data\CartInterface;
use PHPUnit\Framework\TestCase;

/**
 * An unavailable repository must not create an empty cart or accept a write.
 */
class UnavailableCartRepositoryTest extends TestCase
{
    public function testLoad(): void
    {
        $this->expectException(LocalizedException::class);
        (new UnavailableCartRepository())->getActiveForCustomer(1);
    }

    public function testSave(): void
    {
        $cart = $this->createStub(CartInterface::class);
        $this->expectException(LocalizedException::class);
        (new UnavailableCartRepository())->save($cart);
    }
}
