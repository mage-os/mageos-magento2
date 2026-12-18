<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Reports\Model\ResourceModel\Product;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\ConfigurableProduct\Test\Fixture\Attribute as AttributeFixture;
use Magento\ConfigurableProduct\Test\Fixture\Product as ConfigurableProductFixture;
use Magento\Framework\App\ResourceConnection;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorage;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Units sold per product from the daily Bestsellers report, as the product grid's Sales Rank column reads them.
 */
#[DbIsolation(true)]
class UnitsSoldTest extends TestCase
{
    /**
     * @var UnitsSold
     */
    private UnitsSold $unitsSold;

    /**
     * @var DataFixtureStorage
     */
    private DataFixtureStorage $fixtures;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->unitsSold = $objectManager->get(UnitsSold::class);
        $this->fixtures = DataFixtureStorageManager::getStorage();
    }

    #[
        DataFixture(ProductFixture::class, as: 'simple'),
        DataFixture(ProductFixture::class, as: 'unsold'),
        DataFixture(ProductFixture::class, as: 'red'),
        DataFixture(ProductFixture::class, as: 'blue'),
        DataFixture(
            AttributeFixture::class,
            ['options' => [['label' => 'Red', 'sort_order' => 0], ['label' => 'Blue', 'sort_order' => 1]]],
            as: 'attribute'
        ),
        DataFixture(
            ConfigurableProductFixture::class,
            ['_options' => ['$attribute$'], '_links' => ['$red$', '$blue$']],
            as: 'configurable'
        ),
    ]
    public function testCountsUnitsInPeriodAndAddsChildrenToTheirParent(): void
    {
        $simple = (int)$this->fixtures->get('simple')->getId();
        $unsold = (int)$this->fixtures->get('unsold')->getId();
        $red = (int)$this->fixtures->get('red')->getId();
        $blue = (int)$this->fixtures->get('blue')->getId();
        $configurable = (int)$this->fixtures->get('configurable')->getId();

        $this->addReportRows([
            // The aggregate over all stores (store 0) counts; the store view rows repeat the same sales.
            [0, '2026-11-20', $simple, 12],
            [1, '2026-11-20', $simple, 12],
            [0, '2026-11-25', $simple, 3],
            [0, '2026-11-21', $red, 5],
            [0, '2026-11-22', $blue, 2],
            // Before the period.
            [0, '2026-10-01', $simple, 40],
            [0, '2026-10-01', $red, 40],
        ]);

        $from = '2026-11-15';
        $this->assertEquals(
            [$simple => 15.0, $red => 5.0, $blue => 2.0, $configurable => 7.0],
            $this->unitsSold->getUnitsSold([$simple, $unsold, $red, $blue, $configurable], $from)
        );
        $this->assertSame(15.0, $this->unitsSold->getTopUnitsSold($from));
        $this->assertSame(55.0, $this->unitsSold->getUnitsSold([$simple], '2026-10-01')[$simple]);
        $this->assertSame([], $this->unitsSold->getUnitsSold([], $from));
    }

    /**
     * Add rows to the daily Bestsellers report
     *
     * @param array<array{int, string, int, int}> $rows Store ID, period, product ID and units ordered
     * @return void
     */
    private function addReportRows(array $rows): void
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $data = [];
        foreach ($rows as [$storeId, $period, $productId, $qty]) {
            $data[] = [
                'period' => $period,
                'store_id' => $storeId,
                'product_id' => $productId,
                'product_name' => 'Product ' . $productId,
                'product_price' => 10,
                'qty_ordered' => $qty,
                'rating_pos' => 1,
            ];
        }
        $resource->getConnection()->insertMultiple(
            $resource->getTableName('sales_bestsellers_aggregated_daily'),
            $data
        );
    }
}
