<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CmsGraphQl\Model;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Cms\Test\Fixture\Block as BlockFixture;
use Magento\Cms\Test\Fixture\Page as PageFixture;
use Magento\CmsGraphQl\Model\Resolver\Block;
use Magento\CmsGraphQl\Model\Resolver\DataProvider;
use Magento\CmsGraphQl\Model\Resolver\Page;
use Magento\CmsUrlRewriteGraphQl\Model\Resolver\UrlRewrite\CmsUrlResolverIdentity;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Rendered CMS content depends on the entities that its blocks and widgets show.
 */
#[AppArea('graphql'), DbIsolation(false)]
class BlockTagTest extends TestCase
{
    private const WIDGET = '{{widget type="Magento\\CatalogWidget\\Block\\Product\\ProductsList" products_count="5"'
        . ' template="Magento_CatalogWidget::product/widget/content/grid.phtml"'
        . ' conditions_encoded="^[`1`:^[`type`:`Magento||CatalogWidget||Model||Rule||Condition||Combine`,'
        . '`aggregator`:`all`,`value`:`1`,`new_child`:``^]^]"}}';

    /**
     * The resolver cache doesn't notice index changes, so it must not keep content with products.
     *
     * @return void
     */
    #[DataFixture(ProductFixture::class, as: 'product')]
    #[DataFixture(PageFixture::class, ['identifier' => 'widget_page', 'content' => self::WIDGET])]
    #[DataFixture(PageFixture::class, ['identifier' => 'plain_page', 'content' => 'Plain'])]
    public function testPageWithProducts(): void
    {
        $product = DataFixtureStorageManager::getStorage()->get('product');
        $tag = 'cat_p_' . $product->getId();
        $page = $this->getPage('widget_page');

        self::assertStringContainsString($product->getName(), $page['content']);
        self::assertContains($tag, $this->getTags(Page\Identity::class, $page));
        self::assertContains($tag, $this->getTags(CmsUrlResolverIdentity::class, $page));
        self::assertSame([], $this->getTags(Page\ResolverCacheIdentity::class, $page));

        $plain = $this->getPage('plain_page');
        $pageTag = 'cms_p_' . $plain['page_id'];
        self::assertSame(['cms_p', $pageTag], $this->getTags(Page\Identity::class, $plain));
        self::assertSame([$pageTag], $this->getTags(Page\ResolverCacheIdentity::class, $plain));
    }

    /**
     * The resolver cache notices changes of CMS blocks.
     *
     * @return void
     */
    #[DataFixture(BlockFixture::class, ['identifier' => 'nested_block', 'content' => 'Nested'], 'block')]
    #[DataFixture(PageFixture::class, [
        'identifier' => 'block_page',
        'content' => '{{block id="nested_block"}}'
    ])]
    public function testPageWithNestedBlock(): void
    {
        $page = $this->getPage('block_page');

        self::assertSame('Nested', $page['content']);
        self::assertContains('cms_b_nested_block', $this->getTags(Page\Identity::class, $page));
        self::assertSame(
            ['cms_p_' . $page['page_id'], 'cms_b_nested_block'],
            $this->getTags(Page\ResolverCacheIdentity::class, $page)
        );
    }

    /**
     * @return void
     */
    #[DataFixture(ProductFixture::class, as: 'product')]
    #[DataFixture(BlockFixture::class, ['identifier' => 'widget_block', 'content' => self::WIDGET])]
    #[DataFixture(BlockFixture::class, ['identifier' => 'plain_block', 'content' => 'Plain'])]
    public function testBlockWithProducts(): void
    {
        $tag = 'cat_p_' . DataFixtureStorageManager::getStorage()->get('product')->getId();
        $provider = Bootstrap::getObjectManager()->get(DataProvider\Block::class);
        $block = $provider->getBlockByIdentifier('widget_block', $this->getStoreId());
        $plain = $provider->getBlockByIdentifier('plain_block', $this->getStoreId());

        self::assertContains($tag, $this->getTags(Block\Identity::class, ['items' => [$plain, $block]]));
        self::assertNotContains($tag, $this->getTags(Block\Identity::class, ['items' => [$plain]]));
        self::assertSame([], $this->getTags(Block\ResolverCacheIdentity::class, ['items' => [$plain, $block]]));
        self::assertNotEmpty($this->getTags(Block\ResolverCacheIdentity::class, ['items' => [$plain]]));
    }

    /**
     * @param string $identifier
     * @return array
     */
    private function getPage(string $identifier): array
    {
        return Bootstrap::getObjectManager()->get(DataProvider\Page::class)
            ->getDataByPageIdentifier($identifier, $this->getStoreId());
    }

    /**
     * @param string $class
     * @param array $data
     * @return string[]
     */
    private function getTags(string $class, array $data): array
    {
        return Bootstrap::getObjectManager()->get($class)->getIdentities($data);
    }

    /**
     * @return int
     */
    private function getStoreId(): int
    {
        return (int)Bootstrap::getObjectManager()->get(StoreManagerInterface::class)->getStore()->getId();
    }
}
