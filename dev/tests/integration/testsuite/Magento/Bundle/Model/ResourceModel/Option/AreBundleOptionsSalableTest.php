<?php
/**
 * Copyright 2023 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Bundle\Model\ResourceModel\Option;

use Magento\Bundle\Test\Fixture\Link as BundleSelectionFixture;
use Magento\Bundle\Test\Fixture\Option as BundleOptionFixture;
use Magento\Bundle\Test\Fixture\Product as BundleProductFixture;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status as ProductStatus;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Api\StoreRepositoryInterface;
use Magento\Store\Test\Fixture\Group as StoreGroupFixture;
use Magento\Store\Test\Fixture\Store as StoreFixture;
use Magento\Store\Test\Fixture\Website as WebsiteFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class AreBundleOptionsSalableTest extends TestCase
{
    /**
     * @var AreBundleOptionsSalable
     */
    private $areBundleOptionsSalable;

    /**
     * @var ProductRepositoryInterface
     */
    private $productRepository;

    /**
     * @var StoreRepositoryInterface
     */
    private $storeRepository;

    protected function setUp(): void
    {
        $this->areBundleOptionsSalable = Bootstrap::getObjectManager()->create(AreBundleOptionsSalable::class);
        $this->productRepository = Bootstrap::getObjectManager()->get(ProductRepositoryInterface::class);
        $this->storeRepository = Bootstrap::getObjectManager()->get(StoreRepositoryInterface::class);
    }

    #[
        DbIsolation(false),
        DataFixture(WebsiteFixture::class, as: 'website2'),
        DataFixture(StoreGroupFixture::class, ['website_id' => '$website2.id$'], 'group2'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$group2.id$', 'code' => 'store2'], 'store2'),
        DataFixture(ProductFixture::class, ['sku' => 'simple1', 'website_ids' => [1, '$website2.id']], 's1'),
        DataFixture(ProductFixture::class, ['sku' => 'simple2', 'website_ids' => [1, '$website2.id']], 's2'),
        DataFixture(ProductFixture::class, ['sku' => 'simple3', 'website_ids' => [1, '$website2.id']], 's3'),
        DataFixture(BundleSelectionFixture::class, ['sku' => '$s1.sku$'], 'link1'),
        DataFixture(BundleSelectionFixture::class, ['sku' => '$s2.sku$'], 'link2'),
        DataFixture(BundleSelectionFixture::class, ['sku' => '$s3.sku$'], 'link3'),
        DataFixture(BundleOptionFixture::class, ['product_links' => ['$link1$', '$link2$']], 'opt1'),
        DataFixture(BundleOptionFixture::class, ['product_links' => ['$link3$'], 'required' => false], 'opt2'),
        DataFixture(
            BundleProductFixture::class,
            ['sku' => 'bundle1', '_options' => ['$opt1$', '$opt2$'], 'website_ids' => [1, '$website2.id']]
        ),
    ]
    /**
     * @param string $storeCodeForChange
     * @param array $disabledChildren
     * @param string $storeCodeForCheck
     * @param bool $expectedResult
     * @return void
     */
    #[DataProvider('executeDataProvider')]
    public function testExecute(
        string $storeCodeForChange,
        array $disabledChildren,
        string $storeCodeForCheck,
        bool $expectedResult
    ): void {
        $storeForChange = $this->storeRepository->get($storeCodeForChange);
        foreach ($disabledChildren as $childSku) {
            $child = $this->productRepository->get($childSku, true, $storeForChange->getId(), true);
            $child->setStatus(ProductStatus::STATUS_DISABLED);
            $this->productRepository->save($child);
        }

        $bundle = $this->productRepository->get('bundle1');
        $storeForCheck = $this->storeRepository->get($storeCodeForCheck);
        $result = $this->areBundleOptionsSalable->execute((int) $bundle->getId(), (int) $storeForCheck->getId());
        self::assertEquals($expectedResult, $result);
    }

    public static function executeDataProvider(): array
    {
        return [
            ['default', ['simple1'], 'default', true],
            ['default', ['simple3'], 'default', true],
            ['default', ['simple1', 'simple2'], 'default', false],
            ['default', ['simple1', 'simple2'], 'store2', true],
            ['store2', ['simple1', 'simple2', 'simple3'], 'store2', false],
            ['store2', ['simple1', 'simple2', 'simple3'], 'default', true],
            ['admin', ['simple1', 'simple2'], 'default', false],
            ['admin', ['simple1', 'simple2'], 'store2', false],
        ];
    }

    /**
     * A required option decides by the stock of its products, an optional one does not
     *
     * @param array $stock
     * @param int $canChangeQuantity
     * @param bool $required
     * @param bool $expectedResult
     * @return void
     */
    #[
        DataProvider('stockDataProvider'),
        DataFixture(ProductFixture::class, as: 'p'),
        DataFixture(BundleSelectionFixture::class, ['sku' => '$p.sku$'], 'link'),
        DataFixture(BundleOptionFixture::class, ['product_links' => ['$link$']], 'option'),
        DataFixture(BundleProductFixture::class, ['_options' => ['$option$']], 'bundle'),
    ]
    public function testExecuteWithStock(
        array $stock,
        int $canChangeQuantity,
        bool $required,
        bool $expectedResult
    ): void {
        $fixtures = DataFixtureStorageManager::getStorage();
        $productId = (int) $fixtures->get('p')->getId();
        $bundleId = (int) $fixtures->get('bundle')->getId();
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $connection->update(
            $resource->getTableName('cataloginventory_stock_item'),
            $stock + ['manage_stock' => 1, 'backorders' => 0],
            ['product_id = ?' => $productId]
        );
        $connection->update(
            $resource->getTableName('catalog_product_bundle_selection'),
            ['selection_qty' => 5, 'selection_can_change_qty' => $canChangeQuantity],
            ['product_id = ?' => $productId]
        );
        $connection->update(
            $resource->getTableName('catalog_product_bundle_option'),
            ['required' => (int) $required],
            ['option_id IN (?)' => $connection->select()
                ->from($resource->getTableName('catalog_product_bundle_selection'), 'option_id')
                ->where('product_id = ?', $productId)]
        );

        self::assertSame($expectedResult, $this->areBundleOptionsSalable->execute($bundleId, 1));
    }

    /**
     * @return array
     */
    public static function stockDataProvider(): array
    {
        return [
            'enough' => [['qty' => 5, 'is_in_stock' => 1], 0, true, true],
            'too few' => [['qty' => 4, 'is_in_stock' => 1], 0, true, false],
            'too few, backorders' => [['qty' => 4, 'is_in_stock' => 1, 'backorders' => 1], 0, true, true],
            'too few, the customer chooses the quantity' => [['qty' => 4, 'is_in_stock' => 1], 1, true, true],
            'out of stock' => [['qty' => 5, 'is_in_stock' => 0], 0, true, false],
            'out of stock, the customer chooses the quantity' => [['qty' => 5, 'is_in_stock' => 0], 1, true, false],
            'out of stock, optional' => [['qty' => 5, 'is_in_stock' => 0], 0, false, true],
            'unknown quantity' => [['qty' => null, 'is_in_stock' => 1], 0, true, false],
            'stock not managed' => [['qty' => 0, 'is_in_stock' => 0, 'manage_stock' => 0], 0, true, true],
        ];
    }
}
