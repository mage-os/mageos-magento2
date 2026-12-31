<?php

/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogUrlRewrite\Test\Unit\Model;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\CatalogUrlRewrite\Model\CategoryUrlPathGenerator;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CategoryUrlPathGeneratorTest extends TestCase
{
    use MockCreationTrait;

    /** @var CategoryUrlPathGenerator */
    protected $categoryUrlPathGenerator;

    /** @var StoreManagerInterface|MockObject */
    protected $storeManager;

    /** @var ScopeConfigInterface|MockObject */
    protected $scopeConfig;

    /** @var CategoryRepositoryInterface|MockObject */
    protected $categoryRepository;

    /** @var Category|MockObject */
    protected $category;

    protected function setUp(): void
    {
        $this->category = $this->createPartialMockWithReflection(
            Category::class,
            [
                'getUrlPath',
                '__wakeup',
                'getParentId',
                'getLevel',
                'dataHasChangedFor',
                'getUrlKey',
                'getStoreId',
                'getId',
                'formatUrlKey',
                'getName',
                'isObjectNew',
                'getParentCategories'
            ]
        );
        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->categoryRepository = $this->createMock(CategoryRepositoryInterface::class);

        $this->category->method('getParentCategories')
            ->willReturn([]);

        $this->categoryUrlPathGenerator = (new ObjectManager($this))->getObject(
            CategoryUrlPathGenerator::class,
            [
                'storeManager' => $this->storeManager,
                'scopeConfig' => $this->scopeConfig,
                'categoryRepository' => $this->categoryRepository,
            ]
        );
    }

    /**
     * @param int $parentId
     * @param string $urlPath
     * @param int $level
     * @param string $urlKey
     * @param bool $dataChangedForUrlKey
     * @param bool $dataChangedForParentId
     * @param string $result
     */
    #[DataProvider('getUrlPathDataProvider')]
    public function testGetUrlPath(
        $parentId,
        $urlPath,
        $level,
        $urlKey,
        $dataChangedForUrlKey,
        $dataChangedForParentId,
        $result
    ) {
        $this->category->method('getParentId')->willReturn($parentId);
        $this->category->method('isObjectNew')->willReturn(false);
        $this->category->method('getLevel')->willReturn($level);
        $this->category->method('getUrlPath')->willReturn($urlPath);
        $this->category->method('getUrlKey')->willReturn($urlKey);
        $this->category->method('dataHasChangedFor')
            ->willReturnMap([['url_key', $dataChangedForUrlKey], ['parent_id', $dataChangedForParentId]]);

        $this->assertEquals($result, $this->categoryUrlPathGenerator->getUrlPath($this->category));
    }

    /**
     * @return array
     */
    public static function getUrlPathDataProvider()
    {
        $noGenerationLevel = CategoryUrlPathGenerator::MINIMAL_CATEGORY_LEVEL_FOR_PROCESSING - 1;
        return [
            [Category::TREE_ROOT_ID, 'url-path', $noGenerationLevel, '', false, false, ''],
            [13, 'url-path', $noGenerationLevel, '', false, false, 'url-path'],
            [13, 'url-path', $noGenerationLevel, 'url-key', true, false, 'url-key'],
            [13, 'url-path', $noGenerationLevel, 'url-key', false, true, 'url-key'],
        ];
    }

    /**
     * @return array
     */
    public static function getUrlPathWithParentDataProvider()
    {
        $requireGenerationLevel = CategoryUrlPathGenerator::MINIMAL_CATEGORY_LEVEL_FOR_PROCESSING;
        $noGenerationLevel = CategoryUrlPathGenerator::MINIMAL_CATEGORY_LEVEL_FOR_PROCESSING - 1;
        return [
            ['url-key', false, $requireGenerationLevel, 13, 'parent-path', 'parent-path/url-key'],
            ['url-key', false, $requireGenerationLevel, Category::TREE_ROOT_ID, null, 'url-key'],
            ['url-key', true, $noGenerationLevel, Category::TREE_ROOT_ID, null, 'url-key'],
        ];
    }

    /**
     * @param string $urlKey
     * @param bool $isCategoryNew
     * @param bool $level
     * @param int $parentCategoryParentId
     * @param string $parentUrlPath
     * @param string $result
     */
    #[DataProvider('getUrlPathWithParentDataProvider')]
    public function testGetUrlPathWithParent(
        $urlKey,
        $isCategoryNew,
        $level,
        $parentCategoryParentId,
        $parentUrlPath,
        $result
    ) {
        $urlPath = null;
        $parentLevel = CategoryUrlPathGenerator::MINIMAL_CATEGORY_LEVEL_FOR_PROCESSING - 1;
        $this->category->method('getParentId')
            ->willReturn(13);
        $this->category->method('getLevel')
            ->willReturn($level);
        $this->category->method('getUrlPath')->willReturn($urlPath);
        $this->category->method('getUrlKey')->willReturn($urlKey);
        $this->category->method('isObjectNew')->willReturn($isCategoryNew);
        $this->category->method('getStoreId')->willReturn(Store::DEFAULT_STORE_ID);

        $parentCategory = $this->createPartialMockWithReflection(
            Category::class,
            [
                'getUrlPath',
                '__wakeup',
                'getParentId',
                'getLevel',
                'dataHasChangedFor',
                'load',
                'getStoreId',
                'getParentCategories'
            ]
        );
        $parentCategory->method('getParentId')
            ->willReturn($parentCategoryParentId);
        $parentCategory->method('getLevel')->willReturn($parentLevel);
        $parentCategory->method('getUrlPath')->willReturn($parentUrlPath);
        $parentCategory->method('dataHasChangedFor')
            ->willReturnMap([['url_key', false], ['path_ids', false]]);
        $parentCategory->method('getStoreId')->willReturn(Store::DEFAULT_STORE_ID);
        $parentCategory->method('getParentCategories')->willReturn([]);

        $this->categoryRepository->method('get')->with(13)
            ->willReturn($parentCategory);

        $store = $this->createMock(Store::class);
        $store->method('getId')->willReturn(0);
        $this->storeManager->method('getStore')->willReturn($store);

        $this->assertEquals($result, $this->categoryUrlPathGenerator->getUrlPath($this->category));
    }

    /**
     * @return array
     */
    public static function getUrlPathWithSuffixDataProvider()
    {
        return [
            ['url-path', 1, null, '.html', 'url-path.html'],
            ['url-path', null, 1, '.html', 'url-path.html'],
        ];
    }

    /**
     * @param string $urlPath
     * @param int $storeId
     * @param int $categoryStoreId
     * @param string $suffix
     * @param string $result
     */
    #[DataProvider('getUrlPathWithSuffixDataProvider')]
    public function testGetUrlPathWithSuffixAndStore($urlPath, $storeId, $categoryStoreId, $suffix, $result)
    {
        $this->category->method('getStoreId')->willReturn($categoryStoreId);
        $this->category->expects($this->once())->method('getParentId')->willReturn(123);
        $this->category->expects($this->exactly(2))->method('getUrlPath')->willReturn($urlPath);
        $this->category->expects($this->exactly(2))->method('dataHasChangedFor')
            ->willReturnMap([['url_key', false], ['path_ids', false]]);

        $passedStoreId = $storeId ? $storeId : $categoryStoreId;
        $this->scopeConfig->expects($this->once())->method('getValue')
            ->with(CategoryUrlPathGenerator::XML_PATH_CATEGORY_URL_SUFFIX, ScopeInterface::SCOPE_STORE, $passedStoreId)
            ->willReturn($suffix);

        $this->assertEquals(
            $result,
            $this->categoryUrlPathGenerator->getUrlPathWithSuffix($this->category, $storeId)
        );
    }

    public function testGetUrlPathWithSuffixWithoutStore()
    {
        $urlPath = 'url-path';
        $storeId = null;
        $currentStoreId = 1;
        $suffix = '.html';
        $result = 'url-path.html';

        $this->category->method('getStoreId')->willReturn($storeId);
        $this->category->expects($this->once())->method('getParentId')->willReturn(2);
        $this->category->expects($this->exactly(2))->method('getUrlPath')->willReturn($urlPath);
        $this->category->expects($this->exactly(2))->method('dataHasChangedFor')
            ->willReturnMap([['url_key', false], ['path_ids', false]]);

        $store = $this->createMock(Store::class);
        $store->expects($this->once())->method('getId')->willReturn($currentStoreId);
        $this->storeManager->expects($this->exactly(2))->method('getStore')->willReturn($store);
        $this->scopeConfig->expects($this->once())->method('getValue')
            ->with(CategoryUrlPathGenerator::XML_PATH_CATEGORY_URL_SUFFIX, ScopeInterface::SCOPE_STORE, $currentStoreId)
            ->willReturn($suffix);

        $this->assertEquals(
            $result,
            $this->categoryUrlPathGenerator->getUrlPathWithSuffix($this->category, $storeId)
        );
    }

    public function testGetCanonicalUrlPath()
    {
        $this->category->expects($this->once())->method('getId')->willReturn(1);
        $this->assertEquals(
            'catalog/category/view/id/1',
            $this->categoryUrlPathGenerator->getCanonicalUrlPath($this->category)
        );
    }

    /**
     * @return array
     */
    public static function getUrlKeyDataProvider()
    {
        return [
            ['url-key', null, 'url-key'],
            ['', 'category-name', 'category-name'],
        ];
    }

    /**
     * @param string|null|bool $urlKey
     * @param string|null|bool $name
     * @param string $result
     */
    #[DataProvider('getUrlKeyDataProvider')]
    public function testGetUrlKey($urlKey, $name, $result)
    {
        $this->category->expects($this->once())->method('getUrlKey')->willReturn($urlKey);
        $this->category->method('getName')->willReturn($name);
        $this->category->expects($this->once())->method('formatUrlKey')->willReturnArgument(0);

        $this->assertEquals($result, $this->categoryUrlPathGenerator->getUrlKey($this->category));
    }

    /**
     * Parents are read once per store and category inside the callback, and on every call outside of it
     *
     * @return void
     */
    public function testParentUrlPathIsCachedOnlyWhileCallbackRuns(): void
    {
        $reads = 0;
        $parent = $this->createPartialMock(Category::class, []);
        $parent->setData(['id' => 3, 'url_key' => 'old']);
        $categories = [];
        foreach ([1, 2] as $storeId) {
            $category = $this->createPartialMock(Category::class, ['getParentCategories', 'getStoreId']);
            $category->setData(
                ['id' => 4, 'parent_id' => 3, 'path' => '1/2/3/4', 'level' => 3, 'url_key' => 'child']
            );
            $category->setData('url_path', 'old/child');
            $category->setOrigData();
            $category->method('getStoreId')->willReturn($storeId);
            $category->method('getParentCategories')->willReturnCallback(
                static function () use (&$reads, $parent) {
                    $reads++;
                    return [$parent];
                }
            );
            $categories[] = $category;
        }
        $getPaths = fn (): array => array_map(
            fn (Category $category): string => $this->categoryUrlPathGenerator->getUrlPath($category),
            [...$categories, ...$categories]
        );

        $paths = $this->categoryUrlPathGenerator->executeWithParentUrlPathCache($getPaths);
        $this->assertSame(array_fill(0, 4, 'old/child'), $paths);
        $this->assertSame(2, $reads, 'Parents must be read once per store inside the callback');

        $getPaths();
        $this->assertSame(6, $reads, 'Parents must be read on every call outside the callback');

        try {
            $this->categoryUrlPathGenerator->executeWithParentUrlPathCache(
                static function () use ($getPaths): void {
                    $getPaths();
                    intdiv(1, 0);
                }
            );
            $this->fail('An error in the callback must not be caught');
        } catch (\DivisionByZeroError) {
            // Expected, the assertions below check that the cache is gone.
        }
        $this->assertSame(8, $reads, 'A new callback must not reuse the parents of the previous one');
        $getPaths();
        $this->assertSame(12, $reads, 'An error must end the caching');
    }
}
