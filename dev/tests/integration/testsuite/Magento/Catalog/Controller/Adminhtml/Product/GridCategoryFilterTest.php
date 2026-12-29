<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Controller\Adminhtml\Product;

use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Catalog\Test\Fixture\Category;
use Magento\Catalog\Test\Fixture\Product;
use Magento\Framework\App\Area;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\TestCase\AbstractBackendController;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Verify category filtering and labels in the Admin product listing.
 */
#[AppArea(Area::AREA_ADMINHTML)]
#[DataFixture(Category::class, ['name' => 'Outdoor'], 'parent')]
#[DataFixture(Category::class, ['name' => 'Bags', 'parent_id' => '$parent.id$'], 'child')]
#[DataFixture(Product::class, ['sku' => 'grid-parent', 'category_ids' => ['$parent.id$']])]
#[DataFixture(Product::class, ['sku' => 'grid-child', 'category_ids' => ['$child.id$']])]
#[DataFixture(Product::class, ['sku' => 'grid-both', 'category_ids' => ['$parent.id$', '$child.id$']])]
#[DataFixture(Product::class, ['sku' => 'grid-none'])]
class GridCategoryFilterTest extends AbstractBackendController
{
    /** @var string */
    protected $resource = 'Magento_Catalog::products';

    /** @var string */
    protected $uri = 'backend/mui/index/render/?namespace=product_listing';

    /**
     * The filter presents children under their parent when the grid first renders.
     */
    public function testCategoryTree(): void
    {
        $filter = $this->_objectManager->get(UiComponentFactory::class)->create('product_listing')
            ->getComponent('listing_top')->getComponent('listing_filters')->getComponent('category_id');
        $filter->prepare();
        $roots = $filter->getData('config/options');
        $categories = array_column($roots[0]['optgroup'], 'optgroup', 'label');

        self::assertSame(['Bags'], array_column($categories['Outdoor'], 'label'));
    }

    /**
     * A single selection matches direct assignments and still shows all assigned categories.
     */
    public function testDirectAssignments(): void
    {
        $parentId = DataFixtureStorageManager::getStorage()->get('parent')->getId();
        $data = $this->getGridData(['category_id' => [$parentId]]);

        self::assertEquals(2, $data['totalRecords']);
        self::assertEquals(
            ['grid-parent' => 'Outdoor', 'grid-both' => 'Bags, Outdoor'],
            array_column($data['items'], 'category_id', 'sku')
        );
    }

    /**
     * Products matching multiple selected categories must count only once.
     *
     * @param bool $asString
     */
    #[DataProvider('multipleSelectionsProvider')]
    public function testMultipleSelections(bool $asString): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $ids = [$fixtures->get('parent')->getId(), $fixtures->get('child')->getId()];
        $data = $this->getGridData(['category_id' => $asString ? implode(',', $ids) : $ids]);

        self::assertEquals(3, $data['totalRecords']);
        self::assertEqualsCanonicalizing(
            ['grid-parent', 'grid-child', 'grid-both'],
            array_column($data['items'], 'sku')
        );
    }

    /**
     * @return array
     */
    public static function multipleSelectionsProvider(): array
    {
        return [
            'category ID array' => [false],
            'comma-separated category IDs' => [true],
        ];
    }

    /**
     * Store view labels fall back to the default name. Unassigned products remain visible.
     */
    public function testStoreViewLabelsWithoutCategoryFilter(): void
    {
        $storeId = $this->_objectManager->get(StoreManagerInterface::class)->getStore('default')->getId();
        $child = DataFixtureStorageManager::getStorage()->get('child');
        $child->setStoreId($storeId)->setName('Packs');
        $this->_objectManager->get(CategoryResource::class)->saveAttribute($child, 'name');

        $data = $this->getGridData(['store_id' => $storeId, 'sku' => 'grid-']);
        self::assertEquals(
            ['grid-parent' => 'Outdoor', 'grid-child' => 'Packs', 'grid-both' => 'Outdoor, Packs', 'grid-none' => ''],
            array_column($data['items'], 'category_id', 'sku')
        );
    }

    /**
     * Render the configured listing including the column components.
     *
     * @param array $filters
     * @return array
     */
    private function getGridData(array $filters): array
    {
        $this->getRequest()->getHeaders()->addHeaderLine('Accept', 'application/json');
        $this->getRequest()->setMethod('POST')->setParams(['filters' => $filters]);
        $this->dispatch($this->uri);

        $data = json_decode($this->getResponse()->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey('error', $data, $data['error'] ?? '');
        return $data;
    }
}
