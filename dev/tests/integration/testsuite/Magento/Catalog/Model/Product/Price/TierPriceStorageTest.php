<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Product\Price;

use Magento\Catalog\Api\Data\TierPriceInterface;
use Magento\Catalog\Api\Data\TierPriceInterfaceFactory;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Customer\Test\Fixture\CustomerGroup as CustomerGroupFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Test tier price storage model
 */
class TierPriceStorageTest extends TestCase
{
    /**
     * @var TierPriceStorage
     */
    private $model;

    /**
     * @var TierPriceInterfaceFactory
     */
    private $tierPriceFactory;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $objectManager = Bootstrap::getObjectManager();
        $this->model = $objectManager->get(TierPriceStorage::class);
        $this->tierPriceFactory = $objectManager->get(TierPriceInterfaceFactory::class);
    }

    /**
     * A customer group is found whatever the case of its code in the request
     *
     * @return void
     */
    #[
        DataFixture(CustomerGroupFixture::class, ['code' => 'Ärzte'], 'group'),
        DataFixture(ProductFixture::class, as: 'product'),
    ]
    public function testUpdateFindsTheCustomerGroupInAnyCase(): void
    {
        $sku = DataFixtureStorageManager::getStorage()->get('product')->getSku();
        $prices = [];
        foreach (['Ärzte', 'ärzte', 'ÄRZTE'] as $index => $sentGroup) {
            /** @var TierPriceInterface $price */
            $price = $this->tierPriceFactory->create();
            $price->setSku($sku)
                ->setPrice(5.0 - $index)
                ->setPriceType(TierPriceInterface::PRICE_TYPE_FIXED)
                ->setWebsiteId(0)
                ->setCustomerGroup($sentGroup)
                ->setQuantity(2 + $index);
            $prices[] = $price;
        }

        $this->assertSame([], $this->model->update($prices));

        $stored = [];
        foreach ($this->model->get([$sku]) as $price) {
            $stored[(int)$price->getQuantity()] = $price->getCustomerGroup();
        }
        ksort($stored);
        $this->assertSame([2 => 'Ärzte', 3 => 'Ärzte', 4 => 'Ärzte'], $stored);
    }

    /**
     * A process that lives long sees the groups that are created after its first prices
     *
     * @return void
     */
    #[
        DataFixture(ProductFixture::class, as: 'product'),
    ]
    public function testGroupCreatedLaterIsFound(): void
    {
        $price = $this->tierPriceFactory->create();
        $price->setSku(DataFixtureStorageManager::getStorage()->get('product')->getSku())
            ->setPrice(5.0)
            ->setPriceType(TierPriceInterface::PRICE_TYPE_FIXED)
            ->setWebsiteId(0)
            ->setCustomerGroup('created later')
            ->setQuantity(2);
        $this->assertCount(1, $this->model->update([$price]));

        $group = Bootstrap::getObjectManager()->get(CustomerGroupFixture::class)->apply(['code' => 'Created Later']);

        $this->assertSame([], $this->model->update([$price]));
        Bootstrap::getObjectManager()->get(CustomerGroupFixture::class)->revert($group);
    }
}
