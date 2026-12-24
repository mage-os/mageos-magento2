<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Indexer\Product\Category;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Indexer\Product\Category as ProductCategoryIndexer;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Test\Fixture\Category as CategoryFixture;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\View\LayoutInterface;
use Magento\PageCache\Model\Cache\Type;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Cache;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Theme\Block\Html\Topmenu;
use PHPUnit\Framework\TestCase;

/**
 * Verify which cached pages are purged when products of a category are reindexed
 */
class PageCacheTagsTest extends TestCase
{
    #[
        AppArea('adminhtml'),
        Cache(Type::TYPE_IDENTIFIER, true),
        DataFixture(CategoryFixture::class, as: 'parent'),
        DataFixture(CategoryFixture::class, ['parent_id' => '$parent.id$'], 'child'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$child.id$']], 'product')
    ]
    public function testReindexPurgesListingsButNotPagesThatOnlyLinkTheCategory(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $fixtures = DataFixtureStorageManager::getStorage();
        $parentId = $fixtures->get('parent')->getId();
        $childId = $fixtures->get('child')->getId();
        $pageCache = $objectManager->get(Type::class);
        $pages = [
            'parent_listing' => [Product::CACHE_PRODUCT_CATEGORY_TAG . '_' . $parentId],
            'child_listing' => [Product::CACHE_PRODUCT_CATEGORY_TAG . '_' . $childId],
            'page_with_menu' => [Category::CACHE_TAG . '_' . $parentId, Category::CACHE_TAG . '_' . $childId],
        ];
        foreach ($pages as $page => $tags) {
            $pageCache->save('content', $page, $tags);
        }

        $objectManager->get(IndexerRegistry::class)
            ->get(ProductCategoryIndexer::INDEXER_ID)
            ->reindexList([$fixtures->get('product')->getId()]);

        $this->assertFalse($pageCache->load('parent_listing'));
        $this->assertFalse($pageCache->load('child_listing'));
        $this->assertSame('content', $pageCache->load('page_with_menu'));
    }

    #[
        AppArea('adminhtml'),
        Cache(Type::TYPE_IDENTIFIER, true),
        DataFixture(CategoryFixture::class, as: 'parent'),
        DataFixture(CategoryFixture::class, ['parent_id' => '$parent.id$'], 'child')
    ]
    public function testRenamedSubcategoryPurgesPagesWithTopMenu(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $fixtures = DataFixtureStorageManager::getStorage();
        $pageCache = $objectManager->get(Type::class);
        $menu = $objectManager->get(LayoutInterface::class)->createBlock(Topmenu::class);
        $pageCache->save('content', 'page_with_menu', $menu->getIdentities());

        $categoryRepository = $objectManager->get(CategoryRepositoryInterface::class);
        $category = $categoryRepository->get($fixtures->get('child')->getId());
        $category->setName('Renamed subcategory');
        $categoryRepository->save($category);

        $this->assertFalse($pageCache->load('page_with_menu'));
    }
}
