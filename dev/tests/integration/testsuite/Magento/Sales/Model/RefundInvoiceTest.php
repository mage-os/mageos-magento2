<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Sales\Model;

use Magento\Framework\ObjectManagerInterface;
use Magento\Sales\Api\CreditmemoRepositoryInterface;
use Magento\Sales\Api\Data\CreditmemoItemCreationInterfaceFactory;
use Magento\Sales\Api\OrderPaymentRepositoryInterface;
use Magento\Sales\Api\RefundInvoiceInterface;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Refunding an invoice through the API (POST /V1/invoice/:invoiceId/refund) with quantities read from the database
 *
 * @see https://github.com/magento/magento2/issues/40302
 */
#[DbIsolation(true)]
class RefundInvoiceTest extends TestCase
{
    /**
     * A payment method that can refund part of an invoice; offline refunds don't contact the gateway
     */
    private const PAYMENT_METHOD = 'payflowpro';

    /**
     * @var ObjectManagerInterface
     */
    private ObjectManagerInterface $objectManager;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
    }

    #[DataFixture('Magento/Sales/_files/invoice.php')]
    public function testRefundsEverythingWithoutItems(): void
    {
        $creditmemoId = $this->refund($this->getOrderWithRefundablePayment());

        $this->assertSame([2.0], $this->getRefundedQtys($creditmemoId));
        $this->assertSame(2.0, (float)current($this->getOrder()->getItems())->getQtyRefunded());
    }

    #[DataFixture('Magento/Sales/_files/invoice.php')]
    public function testRefundsPartOfAnItemAndThenTheRest(): void
    {
        $order = $this->getOrderWithRefundablePayment();
        $item = $this->objectManager->get(CreditmemoItemCreationInterfaceFactory::class)->create()
            ->setOrderItemId((int)current($order->getItems())->getItemId())
            ->setQty(1);

        $this->assertSame([1.0], $this->getRefundedQtys($this->refund($order, [$item])));
        $this->assertSame([1.0], $this->getRefundedQtys($this->refund($order)));
    }

    /**
     * Refund the invoice of the fixture order offline
     *
     * @param Order $order
     * @param array $items
     * @return int
     */
    private function refund(Order $order, array $items = []): int
    {
        $invoiceId = (int)$order->getInvoiceCollection()->getFirstItem()->getId();

        return (int)$this->objectManager->create(RefundInvoiceInterface::class)->execute($invoiceId, $items);
    }

    /**
     * Switch the invoiced fixture order to a payment method that supports refunds per invoice
     *
     * @return Order
     */
    private function getOrderWithRefundablePayment(): Order
    {
        $payment = $this->getOrder()->getPayment();
        $payment->setMethod(self::PAYMENT_METHOD);
        $this->objectManager->get(OrderPaymentRepositoryInterface::class)->save($payment);

        return $this->getOrder();
    }

    /**
     * Load the fixture order from the database
     *
     * @return Order
     */
    private function getOrder(): Order
    {
        return $this->objectManager->create(Order::class)->loadByIncrementId('100000001');
    }

    /**
     * Quantities of the saved credit memo
     *
     * @param int $creditmemoId
     * @return float[]
     */
    private function getRefundedQtys(int $creditmemoId): array
    {
        $creditmemo = $this->objectManager->create(CreditmemoRepositoryInterface::class)->get($creditmemoId);

        return array_map(static fn ($item): float => (float)$item->getQty(), array_values($creditmemo->getItems()));
    }
}
