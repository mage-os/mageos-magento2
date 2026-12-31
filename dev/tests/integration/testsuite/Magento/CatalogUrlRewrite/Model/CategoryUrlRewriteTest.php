<?php
/**
 * Copyright 2019 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogUrlRewrite\Model;

use Magento\Catalog\Api\CategoryLinkManagementInterface;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\CategoryFactory;
use Magento\Catalog\Model\ResourceModel\CategoryFactory as CategoryResourceFactory;
use Magento\Catalog\Test\Fixture\Category as CategoryFixture;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\CatalogUrlRewrite\Model\Category\ChildrenCategoriesProvider;
use Magento\CatalogUrlRewrite\Model\Map\DataCategoryUrlRewriteDatabaseMap;
use Magento\CatalogUrlRewrite\Model\Map\DataProductUrlRewriteDatabaseMap;
use Magento\CatalogUrlRewrite\Model\ResourceModel\Category\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Api\StoreRepositoryInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Test\Fixture\Store as StoreFixture;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\UrlRewrite\Model\Exception\UrlAlreadyExistsException;
use Magento\UrlRewrite\Model\OptionProvider;
use Magento\UrlRewrite\Model\ResourceModel\UrlRewriteCollection;
use Magento\UrlRewrite\Model\ResourceModel\UrlRewriteCollectionFactory;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Class for category url rewrites tests
 *
 * @magentoDbIsolation enabled
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class CategoryUrlRewriteTest extends TestCase
{
    /** @var ObjectManagerInterface */
    private $objectManager;

    /** @var CategoryFactory */
    private $categoryFactory;

    /** @var UrlRewriteCollectionFactory */
    private $urlRewriteCollectionFactory;

    /** @var CategoryRepositoryInterface */
    private $categoryRepository;

    /** @var CategoryResourceFactory */
    private $categoryResourceFactory;

    /** @var CategoryLinkManagementInterface */
    private $categoryLinkManagment;

    /** @var ProductRepositoryInterface */
    private $productRepository;

    /** @var StoreRepositoryInterface */
    private $storeRepository;

    /** @var ScopeConfigInterface */
    private $config;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->objectManager = Bootstrap::getObjectManager();
        $this->categoryFactory = $this->objectManager->get(CategoryFactory::class);
        $this->urlRewriteCollectionFactory = $this->objectManager->get(UrlRewriteCollectionFactory::class);
        $this->categoryRepository = $this->objectManager->create(CategoryRepositoryInterface::class);
        $this->categoryResourceFactory = $this->objectManager->get(CategoryResourceFactory::class);
        $this->categoryLinkManagment = $this->objectManager->create(CategoryLinkManagementInterface::class);
        $this->productRepository = $this->objectManager->create(ProductRepositoryInterface::class);
        $this->storeRepository = $this->objectManager->create(StoreRepositoryInterface::class);
        $this->config = $this->objectManager->get(ScopeConfigInterface::class);
    }

    /**
     * @magentoConfigFixture default/catalog/seo/generate_category_product_rewrites 1
     * @magentoDataFixture Magento/Catalog/_files/category_with_position.php
     * @param array $data
     * @return void
     */
    #[DataProvider('categoryProvider')]
    public function testUrlRewriteOnCategorySave(array $data): void
    {
        $categoryModel = $this->categoryFactory->create();
        $categoryModel->isObjectNew(true);
        $categoryModel->setData($data['data']);
        $categoryResource = $this->categoryResourceFactory->create();
        $categoryResource->save($categoryModel);
        $this->assertNotNull($categoryModel->getId(), 'The category was not created');
        $urlRewriteCollection = $this->getCategoryRewriteCollection($categoryModel->getId());
        foreach ($urlRewriteCollection as $item) {
            foreach ($data['expected_data'] as $field => $expectedItem) {
                $this->assertEquals(
                    sprintf($expectedItem, $categoryModel->getId()),
                    $item[$field],
                    'The expected data does not match actual value'
                );
            }
        }
    }

    /**
     * @return array
     */
    public static function categoryProvider(): array
    {
        return [
            'without_url_key' => [
                [
                    'data' => [
                        'name' => 'Test Category',
                        'attribute_set_id' => '3',
                        'parent_id' => 2,
                        'path' => '1/2',
                        'is_active' => true,
                    ],
                    'expected_data' => [
                        'request_path' => 'test-category.html',
                        'target_path' => 'catalog/category/view/id/%s',
                    ],
                ],
            ],
            'subcategory_without_url_key' => [
                [
                    'data' => [
                        'name' => 'Test Sub Category',
                        'attribute_set_id' => '3',
                        'parent_id' => 444,
                        'path' => '1/2/444',
                        'is_active' => true,
                    ],
                    'expected_data' => [
                        'request_path' => 'category-1/test-sub-category.html',
                        'target_path' => 'catalog/category/view/id/%s',
                    ],
                ],
            ],
        ];
    }

    /**
     * @magentoConfigFixture default/catalog/seo/generate_category_product_rewrites 1
     * @magentoDataFixture Magento/Catalog/_files/category_tree.php
     * @magentoDataFixture Magento/Catalog/_files/second_product_simple.php
     * @param array $data
     * @return void
     */
    #[DataProvider('productRewriteProvider')]
    public function testCategoryProductUrlRewrite(array $data): void
    {
        $category = $this->categoryRepository->get(402);
        $this->categoryLinkManagment->assignProductToCategories('simple2', [$category->getId()]);
        $productRewriteCollection = $this->getProductRewriteCollection(array_keys($category->getParentCategories()));
        $this->assertRewrites($productRewriteCollection, $data);
    }

    /**
     * @return array
     */
    public static function productRewriteProvider(): array
    {
        return [
            [
                [
                    [
                        'request_path' => 'category-1/category-1-1/category-1-1-1/simple-product2.html',
                        'target_path' => 'catalog/product/view/id/6/category/402',
                    ],
                    [
                        'request_path' => 'category-1/simple-product2.html',
                        'target_path' => 'catalog/product/view/id/6/category/400',
                    ],
                    [
                        'request_path' => 'category-1/category-1-1/simple-product2.html',
                        'target_path' => 'catalog/product/view/id/6/category/401',
                    ],
                ],
            ],
        ];
    }

    /**
     * @magentoConfigFixture default/catalog/seo/generate_category_product_rewrites 1
     * @magentoDataFixture Magento/CatalogUrlRewrite/_files/categories_with_products.php
     * @magentoAppIsolation enabled
     * @param array $data
     * @return void
     */
    #[DataProvider('existingUrlProvider')]
    public function testUrlRewriteOnCategorySaveWithExistingUrlKey(array $data): void
    {
        $this->expectException(UrlAlreadyExistsException::class);
        $this->expectExceptionMessage((string)__('URL key for specified store already exists.'));
        $category = $this->categoryFactory->create();
        $category->setData($data);
        $categoryResource = $this->categoryResourceFactory->create();
        $categoryResource->save($category);
    }

    /**
     * @return array
     */
    public static function existingUrlProvider(): array
    {
        return [
            'with_specified_existing_product_url_key' => [
                'data' => [
                    'name' => 'Test Category',
                    'attribute_set_id' => '3',
                    'parent_id' => 2,
                    'path' => '1/2',
                    'is_active' => true,
                    'url_key' => 'simple-product',
                ],
            ],
            'with_autogenerated_existing_product_url_key' => [
                'data' => [
                    'name' => 'Simple Product',
                    'attribute_set_id' => '3',
                    'parent_id' => 2,
                    'path' => '1/2',
                    'is_active' => true,
                ],
            ],
            'with_specified_existing_category_url_key' => [
                'data' => [
                    'name' => 'Test Category',
                    'attribute_set_id' => '3',
                    'parent_id' => 2,
                    'path' => '1/2',
                    'is_active' => true,
                    'url_key' => 'category-1',
                ],
            ],
            'with_autogenerated_existing_category_url_key' => [
                'data' => [
                    'name' => 'Category 1',
                    'attribute_set_id' => '3',
                    'parent_id' => 2,
                    'path' => '1/2',
                    'is_active' => true,
                ],
            ],
        ];
    }

    /**
     * @magentoConfigFixture default/catalog/seo/generate_category_product_rewrites 1
     * @magentoDataFixture Magento/Catalog/_files/category_product.php
     * @magentoDataFixture Magento/Catalog/_files/catalog_category_with_slash.php
     * @param array $data
     * @return void
     */
    #[DataProvider('categoryMoveProvider')]
    public function testUrlRewriteOnCategoryMove(array $data): void
    {
        $categoryId = $data['data']['id'];
        $category = $this->categoryRepository->get($categoryId);
        $category->move($data['data']['pid'], $data['data']['aid']);
        $productRewriteCollection = $this->getProductRewriteCollection(array_keys($category->getParentCategories()));
        $categoryRewriteCollection = $this->getCategoryRewriteCollection($categoryId);
        $this->assertRewrites($categoryRewriteCollection, $data['expected_data']['category']);
        $this->assertRewrites($productRewriteCollection, $data['expected_data']['product']);
    }

    /**
     * @return array
     */
    public static function categoryMoveProvider(): array
    {
        return [
            'append_category' => [
                [
                    'data' => [
                        'id' => '333',
                        'pid' => '3331',
                        'aid' => '0',
                    ],
                    'expected_data' => [
                        'category' => [
                            [
                                'request_path' => 'category-1.html',
                                'target_path' => 'category-with-slash-symbol/category-1.html',
                                'redirect_type' => OptionProvider::PERMANENT,
                            ],
                            [
                                'request_path' => 'category-with-slash-symbol/category-1.html',
                                'target_path' => 'catalog/category/view/id/333',
                            ],
                        ],
                        'product' => [
                            [
                                'request_path' => 'category-with-slash-symbol/simple-product-three.html',
                                'target_path' => 'catalog/product/view/id/333/category/3331',
                            ],
                            [
                                'request_path' => 'category-with-slash-symbol/category-1/simple-product-three.html',
                                'target_path' => 'catalog/product/view/id/333/category/333',
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @magentoConfigFixture default/catalog/seo/generate_category_product_rewrites 1
     * @magentoDataFixture Magento/Catalog/_files/category.php
     * @magentoAppArea adminhtml
     * @return void
     */
    public function testUrlRewritesAfterCategoryDelete(): void
    {
        $categoryId = 333;
        $categoryItemIds = $this->getCategoryRewriteCollection($categoryId)->getAllIds();
        $this->categoryRepository->deleteByIdentifier($categoryId);
        $this->assertEmpty(
            array_intersect($this->getAllRewriteIds(), $categoryItemIds),
            'Not all expected category url rewrites were deleted'
        );
    }

    /**
     * @magentoConfigFixture default/catalog/seo/generate_category_product_rewrites 1
     * @magentoAppArea adminhtml
     * @magentoDataFixture Magento/CatalogUrlRewrite/_files/categories_with_product_ids.php
     * @return void
     */
    public function testUrlRewritesAfterCategoryWithProductsDelete(): void
    {
        $category = $this->categoryRepository->get(3);
        $childIds = explode(',', $category->getAllChildren());
        $productRewriteIds = $this->getProductRewriteCollection($childIds)->getAllIds();
        $categoryItemIds = $this->getCategoryRewriteCollection($childIds)->getAllIds();
        $this->categoryRepository->deleteByIdentifier($category->getId());
        $allIds = $this->getAllRewriteIds();
        $this->assertEmpty(
            array_intersect($allIds, $categoryItemIds),
            'Not all expected category url rewrites were deleted'
        );
        $this->assertEmpty(
            array_intersect($allIds, $productRewriteIds),
            'Not all expected category-product url rewrites were deleted'
        );
    }

    /**
     * @magentoConfigFixture default/catalog/seo/generate_category_product_rewrites 1
     * @magentoDataFixture Magento/Store/_files/second_store.php
     * @magentoDataFixture Magento/Catalog/_files/category.php
     * @return void
     */
    public function testCategoryUrlRewritePerStoreViews(): void
    {
        $urlSuffix = $this->config->getValue(
            CategoryUrlPathGenerator::XML_PATH_CATEGORY_URL_SUFFIX,
            ScopeInterface::SCOPE_STORE
        );
        $urlKeySecondStore = 'url-key-for-second-store';
        $secondStoreId = $this->storeRepository->get('fixture_second_store')->getId();
        $categoryId = 333;
        $category = $this->categoryRepository->get($categoryId);
        $urlKeyFirstStore = $category->getUrlKey();
        $category->setStoreId($secondStoreId);
        $category->setUrlKey($urlKeySecondStore);
        $categoryResource = $this->categoryResourceFactory->create();
        $categoryResource->save($category);
        $urlRewriteItems = $this->getCategoryRewriteCollection($categoryId)->getItems();
        foreach ($urlRewriteItems as $item) {
            $item->getData('store_id') == $secondStoreId
                ? $this->assertEquals($urlKeySecondStore . $urlSuffix, $item->getRequestPath())
                : $this->assertEquals($urlKeyFirstStore . $urlSuffix, $item->getRequestPath());
        }
    }

    /**
     * Moving a category in the scope of one store view must keep the rewrites of the other store views
     *
     * Without database isolation, because the store fixture creates index tables.
     *
     * @return void
     */
    #[
        AppArea('adminhtml'),
        AppIsolation(true),
        DbIsolation(false),
        Config('catalog/seo/generate_category_product_rewrites', 1),
        DataFixture(StoreFixture::class, as: 'second_store'),
        DataFixture(CategoryFixture::class, ['url_key' => 'old-parent'], 'old_parent'),
        DataFixture(CategoryFixture::class, ['url_key' => 'moved', 'parent_id' => '$old_parent.id$'], 'moved'),
        DataFixture(CategoryFixture::class, ['url_key' => 'child', 'parent_id' => '$moved.id$'], 'child'),
        DataFixture(ProductFixture::class, ['url_key' => 'item', 'category_ids' => ['$child.id$']], 'product'),
    ]
    public function testUrlRewritesPerStoreViewAfterMoveInStoreViewScope(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $movedId = (int)$fixtures->get('moved')->getId();
        $childId = (int)$fixtures->get('child')->getId();
        $productId = (int)$fixtures->get('product')->getId();
        $defaultStoreId = (int)$this->storeRepository->get('default')->getId();
        $secondStoreId = (int)$fixtures->get('second_store')->getId();

        // The fixtures save the categories one by one, which leaves outdated child ids cached in this process.
        $this->objectManager->get(ChildrenCategoriesProvider::class)->_resetState();
        $this->categoryRepository->get($movedId, $secondStoreId)->move(2, null);

        foreach ([$defaultStoreId, $secondStoreId] as $storeId) {
            $this->assertEquals(
                [
                    'moved.html' => "catalog/category/view/id/$movedId",
                    'moved/child.html' => "catalog/category/view/id/$childId",
                ],
                $this->getTargetPaths([$movedId, $childId], DataCategoryUrlRewriteDatabaseMap::ENTITY_TYPE, $storeId),
                'Wrong category url rewrites in store ' . $storeId
            );
            $productPaths = $this->getTargetPaths(
                [$productId],
                DataProductUrlRewriteDatabaseMap::ENTITY_TYPE,
                $storeId
            );
            $this->assertSame(
                "catalog/product/view/id/$productId/category/$childId",
                $productPaths['moved/child/item.html'] ?? null,
                'Missing product url rewrite of the child category in store ' . $storeId
            );
        }

        // The category fixtures are saved in the default store view, so only that one has old urls to redirect.
        $this->assertEquals(
            ['old-parent/moved.html' => 'moved.html', 'old-parent/moved/child.html' => 'moved/child.html'],
            $this->getTargetPaths(
                [$movedId, $childId],
                DataCategoryUrlRewriteDatabaseMap::ENTITY_TYPE,
                $defaultStoreId,
                OptionProvider::PERMANENT
            ),
            'Wrong redirects from the old category urls'
        );
    }

    /**
     * Get the target paths of the url rewrites of entities in a store view, by request path
     *
     * @param int[] $entityIds
     * @param string $entityType
     * @param int $storeId
     * @param int $redirectType
     * @return string[]
     */
    private function getTargetPaths(array $entityIds, string $entityType, int $storeId, int $redirectType = 0): array
    {
        $collection = $this->urlRewriteCollectionFactory->create()
            ->addFieldToFilter(UrlRewrite::ENTITY_ID, ['in' => $entityIds])
            ->addFieldToFilter(UrlRewrite::ENTITY_TYPE, $entityType)
            ->addFieldToFilter(UrlRewrite::STORE_ID, $storeId)
            ->addFieldToFilter(UrlRewrite::REDIRECT_TYPE, $redirectType);

        return array_column($collection->getData(), UrlRewrite::TARGET_PATH, UrlRewrite::REQUEST_PATH);
    }

    /**
     * Get products url rewrites collection referred to categories
     *
     * @param string|array $categoryId
     * @return UrlRewriteCollection
     */
    private function getProductRewriteCollection($categoryId): UrlRewriteCollection
    {
        $condition = is_array($categoryId) ? ['in' => $categoryId] : $categoryId;
        $productRewriteCollection = $this->urlRewriteCollectionFactory->create();
        $productRewriteCollection
            ->join(
                ['p' => Product::TABLE_NAME],
                'main_table.url_rewrite_id = p.url_rewrite_id',
                'category_id'
            )
            ->addFieldToFilter('category_id', $condition)
            ->addFieldToFilter(UrlRewrite::ENTITY_TYPE, ['eq' => DataProductUrlRewriteDatabaseMap::ENTITY_TYPE]);

        return $productRewriteCollection;
    }

    /**
     * Retrieve all rewrite ids
     *
     * @return array
     */
    private function getAllRewriteIds(): array
    {
        $urlRewriteCollection = $this->urlRewriteCollectionFactory->create();

        return $urlRewriteCollection->getAllIds();
    }

    /**
     * Get category url rewrites collection
     *
     * @param string|array $categoryId
     * @return UrlRewriteCollection
     */
    private function getCategoryRewriteCollection($categoryId): UrlRewriteCollection
    {
        $condition = is_array($categoryId) ? ['in' => $categoryId] : $categoryId;
        $categoryRewriteCollection = $this->urlRewriteCollectionFactory->create();
        $categoryRewriteCollection->addFieldToFilter(UrlRewrite::ENTITY_ID, $condition)
            ->addFieldToFilter(UrlRewrite::ENTITY_TYPE, ['eq' => DataCategoryUrlRewriteDatabaseMap::ENTITY_TYPE]);

        return $categoryRewriteCollection;
    }

    /**
     * Check that actual data contains of expected values
     *
     * @param UrlRewriteCollection $collection
     * @param array $expectedData
     * @return void
     */
    private function assertRewrites(UrlRewriteCollection $collection, array $expectedData): void
    {
        $collectionItems = $collection->toArray()['items'];
        foreach ($collectionItems as $item) {
            $found = false;
            foreach ($expectedData as $expectedItem) {
                $found = array_intersect_assoc($item, $expectedItem) == $expectedItem;
                if ($found) {
                    break;
                }
            }
            $this->assertTrue($found, 'The actual data does not contains of expected values');
        }
    }
}
