<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Block\Product\ListProduct;

use Magento\Catalog\Block\Product\ListProduct;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Catalog\Test\Fixture\Product;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

class ListingActionsTest extends TestCase
{
    #[AppArea('frontend')]
    #[AppIsolation(true)]
    #[Config('wishlist/general/active', '0', ScopeInterface::SCOPE_STORE)]
    #[DataFixture(Product::class, as: 'product')]
    public function testDirectPurchasePostsToCartWithoutWishlist(): void
    {
        $product = DataFixtureStorageManager::getStorage()->get('product');
        $button = $this->getCartButton((int)$product->getId());
        self::assertFalse($button->hasAttribute('data-mage-init'));
        $post = json_decode($button->getAttribute('data-post'), true, 512, JSON_THROW_ON_ERROR);
        self::assertStringContainsString('checkout/cart/add/', $post['action']);
        self::assertSame((int)$product->getId(), $post['data']['product']);
    }

    #[AppArea('frontend')]
    #[AppIsolation(true)]
    #[Config('wishlist/general/active', '0', ScopeInterface::SCOPE_STORE)]
    #[DataFixture(Product::class, ['options' => [['title' => 'Engraving', 'is_require' => true]]], as: 'product')]
    public function testRequiredOptionsRedirectToProduct(): void
    {
        $product = DataFixtureStorageManager::getStorage()->get('product');
        $button = $this->getCartButton((int)$product->getId());
        self::assertFalse($button->hasAttribute('data-post'));
        $config = json_decode($button->getAttribute('data-mage-init'), true, 512, JSON_THROW_ON_ERROR);
        self::assertStringContainsString('options=cart', $config['redirectUrl']['url']);
    }

    /**
     * Render the legacy listing with a single product and no wishlist link.
     *
     * @param int $productId
     * @return \DOMElement
     */
    private function getCartButton(int $productId): \DOMElement
    {
        $objectManager = Bootstrap::getObjectManager();
        $collection = $objectManager->get(CollectionFactory::class)->create()
            ->addAttributeToSelect(['name', 'price', 'status', 'required_options'])
            ->addIdFilter($productId);
        $page = $objectManager->get(PageFactory::class)->create();
        $page->addHandle('default');
        $layout = $page->getLayout();
        $block = $layout->createBlock(ListProduct::class);
        $block->setCollection($collection);
        $block->setTemplate('Magento_Catalog::product/listing.phtml');

        $document = new \DOMDocument();
        $document->loadHTML($block->toHtml(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        self::assertSame(0, $xpath->query('//*[@data-action="add-to-wishlist"]')->length);
        $button = $xpath->query('//button[contains(@class, "tocart")]')->item(0);
        self::assertInstanceOf(\DOMElement::class, $button);
        return $button;
    }
}
