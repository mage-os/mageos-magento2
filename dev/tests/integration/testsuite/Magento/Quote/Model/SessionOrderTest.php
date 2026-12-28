<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Quote\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Cart\MissingOrder;
use Magento\Quote\Model\Cart\OrderIdCheckerInterface;
use Magento\Quote\Model\Cart\UnavailableOrderIds;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\OrderFactory;
use Magento\Sales\Model\OrderIncrementIdChecker;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Check order lookup and reservation with and without a connected order provider.
 */
class SessionOrderTest extends TestCase
{
    public function testOrderFactoryAndIdChecker(): void
    {
        $manager = Bootstrap::getObjectManager();
        $order = $manager->get(OrderFactory::class)->create(['data' => ['increment_id' => 'order-123']]);

        self::assertInstanceOf(Order::class, $order);
        self::assertSame('order-123', $order->getIncrementId());
        self::assertInstanceOf(OrderIncrementIdChecker::class, $manager->get(OrderIdCheckerInterface::class));
    }

    public function testSessionWithNoOrderProvider(): void
    {
        $order = new MissingOrder();
        self::assertNull($order->loadByIncrementId('order-123')->getId());
        self::assertNull($order->load(123)->getIncrementId());

        $this->expectException(LocalizedException::class);
        (new UnavailableOrderIds())->isIncrementIdUsed('order-123');
    }
}
