<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Payment\Gateway\Data;

use Magento\Payment\Gateway\Data\Order\OrderAdapter;
use Magento\Payment\Gateway\Data\Quote\QuoteAdapter;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Verify the shared gateway builds the adapter for the actual payment context.
 */
class PaymentAdapterTest extends TestCase
{
    public function testCartPayment(): void
    {
        $manager = Bootstrap::getObjectManager();
        $quote = $manager->create(Quote::class)->setReservedOrderId('cart-reference');
        $payment = $manager->create(Quote\Payment::class)->setQuote($quote);
        $data = $manager->get(PaymentDataObjectFactoryInterface::class)->create($payment);

        self::assertSame($payment, $data->getPayment());
        self::assertInstanceOf(QuoteAdapter::class, $data->getOrder());
        self::assertSame('cart-reference', $data->getOrder()->getOrderIncrementId());
    }

    public function testOrderPayment(): void
    {
        $manager = Bootstrap::getObjectManager();
        $order = $manager->create(Order::class)->setIncrementId('order-reference');
        $payment = $manager->create(Order\Payment::class)->setOrder($order);
        $data = $manager->get(PaymentDataObjectFactoryInterface::class)->create($payment);

        self::assertSame($payment, $data->getPayment());
        self::assertInstanceOf(OrderAdapter::class, $data->getOrder());
        self::assertSame('order-reference', $data->getOrder()->getOrderIncrementId());
    }
}
