<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Tax\Model;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\CheckoutApi\Model\UnavailableOrderTaxes;
use Magento\Tax\Api\OrderTaxManagementInterface;
use Magento\Tax\Model\ResourceModel\Sales\Order\Tax\Collection;
use Magento\Tax\Model\ResourceModel\Sales\Order\Tax\CollectionFactory;
use Magento\Tax\Model\Sales\Order\TaxManagement;
use Magento\Tax\Setup\TaxSetup;
use Magento\Tax\Setup\TaxSetupFactory;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Verify the providers used by product setup, tax totals and order documents.
 */
class OrderTaxServicesTest extends TestCase
{
    public function testOrderProviders(): void
    {
        $manager = Bootstrap::getObjectManager();
        self::assertInstanceOf(TaxManagement::class, $manager->get(OrderTaxManagementInterface::class));
        self::assertInstanceOf(Collection::class, $manager->get(CollectionFactory::class)->create());
        self::assertInstanceOf(TaxSetup::class, $manager->get(TaxSetupFactory::class)->create());
    }

    public function testMissingOrderProvider(): void
    {
        $this->expectException(NoSuchEntityException::class);
        (new UnavailableOrderTaxes())->getOrderTaxDetails(123);
    }
}
