<?php
/**
 * Copyright 2013 Adobe
 * All Rights Reserved.
 */
namespace Magento\Catalog\Block\Product;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Block\Product\Widget\NewWidget;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Test\Fixture\Website as WebsiteFixture;
use Magento\TestFramework\Fixture\Cache;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;

/**
 * Test class for \Magento\Catalog\Block\Product\New.
 *
 * @magentoDataFixture Magento/Catalog/_files/products_new.php
 * @magentoDbIsolation disabled
 */
class NewTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var \Magento\Catalog\Block\Product\NewProduct
     */
    protected $_block;

    protected function setUp(): void
    {
        /**
         * @var \Magento\Customer\Api\GroupManagementInterface $groupManagement
         */
        $groupManagement = \Magento\TestFramework\Helper\Bootstrap::getObjectManager()
            ->get(\Magento\Customer\Api\GroupManagementInterface::class);
        $notLoggedInId = $groupManagement->getNotLoggedInGroup()->getId();

        \Magento\TestFramework\Helper\Bootstrap::getInstance()->loadArea(\Magento\Framework\App\Area::AREA_FRONTEND);
        \Magento\TestFramework\Helper\Bootstrap::getObjectManager()->get(
            \Magento\Framework\App\Http\Context::class
        )->setValue(
            \Magento\Customer\Model\Context::CONTEXT_GROUP,
            $notLoggedInId,
            $notLoggedInId
        );
        $this->_block = \Magento\TestFramework\Helper\Bootstrap::getObjectManager()->get(
            \Magento\Framework\View\LayoutInterface::class
        )->createBlock(
            \Magento\Catalog\Block\Product\NewProduct::class
        );
    }

    public function testGetCacheKeyInfo()
    {
        $info = $this->_block->getCacheKeyInfo();
        $keys = array_keys($info);

        /** order and values of cache key info elements is important */

        $this->assertSame(0, array_shift($keys));
        $this->assertEquals('CATALOG_PRODUCT_NEW', $info[0]);

        $this->assertSame(1, array_shift($keys));
        $this->assertEquals(
            \Magento\TestFramework\Helper\Bootstrap::getObjectManager()->get(
                \Magento\Store\Model\StoreManagerInterface::class
            )->getStore()->getId(),
            $info[1]
        );

        $this->assertSame(2, array_shift($keys));

        $themeModel = \Magento\TestFramework\Helper\Bootstrap::getObjectManager()->get(
            \Magento\Framework\View\DesignInterface::class
        )->getDesignTheme();

        $this->assertEquals($themeModel->getId() ?: null, $info[2]);

        $this->assertSame(3, array_shift($keys));
        $this->assertEquals(
            \Magento\TestFramework\Helper\Bootstrap::getObjectManager()->get(
                \Magento\Customer\Model\Session::class
            )->getCustomerGroupId(),
            $info[3]
        );

        $this->assertSame('template', array_shift($keys));

        /**
         * This block is implemented without template by default (invalid).
         * Having the cache key fragment with empty value can potentially lead to caching bugs
         */
        $this->assertSame(4, array_shift($keys));
        $this->assertNotEquals('', $info[4]);
    }

    public function testSetGetProductsCount()
    {
        $this->assertEquals(
            \Magento\Catalog\Block\Product\NewProduct::DEFAULT_PRODUCTS_COUNT,
            $this->_block->getProductsCount()
        );
        $this->_block->setProductsCount(100);
        $this->assertEquals(100, $this->_block->getProductsCount());
    }

    public function testToHtml()
    {
        $this->assertEmpty($this->_block->getProductCollection());

        $this->_block->setProductsCount(5);
        $this->_block->setTemplate('product/widget/new/content/new_list.phtml');
        $this->_block->setLayout(
            \Magento\TestFramework\Helper\Bootstrap::getObjectManager()->get(
                \Magento\Framework\View\LayoutInterface::class
            )
        );

        $html = $this->_block->toHtml();
        $this->assertNotEmpty($html);
        $this->assertStringContainsString('New Product', $html);
        $this->assertInstanceOf(
            \Magento\Catalog\Model\ResourceModel\Product\Collection::class,
            $this->_block->getProductCollection()
        );
    }

    /**
     * A page built from warm widget HTML still needs the product tags.
     */
    #[Cache(AbstractBlock::CACHE_GROUP, true)]
    public function testCachedWidgetProductIdentities(): void
    {
        $layout = $this->_block->getLayout();
        $create = static function () use ($layout): NewWidget {
            $widget = $layout->createBlock(NewWidget::class);
            $widget->setCacheKey('new_products_test');
            $widget->setDisplayType(NewWidget::DISPLAY_TYPE_NEW_PRODUCTS);
            $widget->setTemplate('Magento_Catalog::product/widget/new/content/new_grid.phtml');
            return $widget;
        };

        $widget = $create();
        $this->assertNotSame(AbstractBlock::CUSTOM_CACHE_KEY_PREFIX . 'new_products_test', $widget->getCacheKey());
        $html = $widget->toHtml();
        $this->assertStringContainsString('New Product', $html);
        $product = $widget->getProductCollection()->getFirstItem();
        $tag = Product::CACHE_TAG . '_' . $product->getId();
        $this->assertContains($tag, $widget->getIdentities());
        $this->assertContains(NewProduct::CACHE_TAG, $widget->getIdentities());

        $cached = $create();
        $this->assertSame($html, $cached->toHtml());
        $this->assertNull($cached->getProductCollection());
        $this->assertSame($widget->getIdentities(), $cached->getIdentities());

        Bootstrap::getObjectManager()->get(CacheInterface::class)->clean([$tag]);
        $refreshed = $create();
        $refreshed->toHtml();
        $this->assertNotNull($refreshed->getProductCollection());
    }

    /**
     * A product that is temporarily invisible can enter the widget without an edit to its dates.
     */
    #[
        Cache(AbstractBlock::CACHE_GROUP, true),
        DataFixture(
            ProductFixture::class,
            ['visibility' => Visibility::VISIBILITY_NOT_VISIBLE, 'news_from_date' => '2000-01-01'],
            'hidden'
        ),
        DataFixture(ProductFixture::class, as: 'ordinary')
    ]
    public function testCachedWidgetTracksHiddenNewProducts(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $hidden = $fixtures->get('hidden');
        $tag = Product::CACHE_TAG . '_' . $hidden->getId();

        $widget = $this->createHiddenProductWidget();
        $html = $widget->toHtml();
        self::assertStringNotContainsString($hidden->getName(), $html);
        self::assertContains($tag, $widget->getIdentities());
        $ordinaryTag = Product::CACHE_TAG . '_' . $fixtures->get('ordinary')->getId();
        self::assertNotContains($ordinaryTag, $widget->getIdentities());

        $cached = $this->createHiddenProductWidget();
        self::assertSame($html, $cached->toHtml());
        self::assertNull($cached->getProductCollection());
        self::assertSame($widget->getIdentities(), $cached->getIdentities());

        Bootstrap::getObjectManager()->get(CacheInterface::class)->clean([$tag]);
        $refreshed = $this->createHiddenProductWidget();
        $refreshed->toHtml();
        self::assertNotNull($refreshed->getProductCollection());
    }

    /**
     * A product with new dates enters the widget when it is added to another website.
     */
    #[
        DataFixture(WebsiteFixture::class, as: 'website'),
        DataFixture(ProductFixture::class, ['news_from_date' => '2000-01-01'], 'dated'),
        DataFixture(ProductFixture::class, as: 'ordinary')
    ]
    public function testAddingANewProductToAWebsiteRefreshesWidgets(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $repository = Bootstrap::getObjectManager()->get(ProductRepositoryInterface::class);
        foreach (['dated' => true, 'ordinary' => false] as $name => $expected) {
            $product = $repository->get($fixtures->get($name)->getSku(), true, 0, true);
            $product->setWebsiteIds([1, $fixtures->get('website')->getId()])->save();
            self::assertSame($expected, in_array(NewProduct::CACHE_TAG, $product->getIdentities(), true), $name);
        }
    }

    /**
     * @return NewWidget
     */
    private function createHiddenProductWidget(): NewWidget
    {
        $widget = $this->_block->getLayout()->createBlock(NewWidget::class);
        $widget->setCacheKey('hidden_new_product');
        $widget->setDisplayType(NewWidget::DISPLAY_TYPE_NEW_PRODUCTS);
        $widget->setTemplate('Magento_Catalog::product/widget/new/content/new_grid.phtml');
        return $widget;
    }

    /**
     * The unfiltered widget can admit any product in the store.
     */
    public function testRecentlyAddedWidgetTracksStoreListing(): void
    {
        $widget = $this->_block->getLayout()->createBlock(NewWidget::class);
        $widget->setDisplayType(NewWidget::DISPLAY_TYPE_ALL_PRODUCTS);
        $widget->setTemplate('Magento_Catalog::product/widget/new/content/new_grid.phtml');
        $widget->toHtml();
        $rootId = Bootstrap::getObjectManager()->get(StoreManagerInterface::class)->getStore()->getRootCategoryId();
        self::assertContains(Category::CACHE_TAG . '_' . $rootId, $widget->getIdentities());
        self::assertContains(Product::CACHE_PRODUCT_CATEGORY_TAG . '_' . $rootId, $widget->getIdentities());
    }

    /**
     * @covers \Magento\Catalog\Block\Product\Widget\NewWidget::getCacheKeyInfo
     */
    public function testNewWidgetGetCacheKeyInfo()
    {
        $block = \Magento\TestFramework\Helper\Bootstrap::getObjectManager()->get(
            \Magento\Framework\View\LayoutInterface::class
        )->createBlock(
            \Magento\Catalog\Block\Product\Widget\NewWidget::class
        );

        $requestParams = ['test' => 'data'];

        $block->getRequest()->setParams($requestParams);

        $info = $block->getCacheKeyInfo();

        $this->assertEquals('CATALOG_PRODUCT_NEW', $info[0]);
        $this->assertEquals(json_encode($requestParams), $info[8]);

        $currentStore = \Magento\TestFramework\Helper\Bootstrap::getObjectManager()->get(
            \Magento\Store\Model\StoreManagerInterface::class
        )->getStore();

        $this->assertSame($currentStore->getDefaultCurrency()->getCode(), $info[9]);
    }
}
