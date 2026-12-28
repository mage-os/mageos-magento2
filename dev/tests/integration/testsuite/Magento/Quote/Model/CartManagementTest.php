<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Quote\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Check order submission remains available only through the order service.
 */
class CartManagementTest extends TestCase
{
    #[DbIsolation(true)]
    public function testCartOnlyServiceKeepsTheCartActive(): void
    {
        $manager = Bootstrap::getObjectManager();
        $service = $manager->create(CartManagement::class);
        $cartId = $service->createEmptyCart();

        try {
            $service->placeOrder($cartId);
            self::fail('Order submission needs an order provider.');
        } catch (LocalizedException $exception) {
            self::assertSame((string)__('Order placement is unavailable.'), $exception->getMessage());
        }

        $cart = $manager->get(CartRepositoryInterface::class)->getActive($cartId);
        self::assertTrue((bool)$cart->getCustomerIsGuest());
        self::assertEmpty($cart->getReservedOrderId());
    }

    public function testOrderServiceSelectedWithSalesEnabled(): void
    {
        $service = Bootstrap::getObjectManager()->get(CartManagementInterface::class);
        self::assertInstanceOf(QuoteManagement::class, $service);
    }
}
