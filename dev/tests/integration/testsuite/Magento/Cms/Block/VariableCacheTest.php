<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Cms\Block;

use Magento\Cms\Model\Page as PageModel;
use Magento\Cms\Test\Fixture\Block as BlockFixture;
use Magento\Framework\App\Cache\Type\Block as BlockCache;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Cache;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Variable\Model\Variable;
use Magento\Variable\Model\Variable\CacheTagCollector;
use PHPUnit\Framework\TestCase;

/**
 * Cache identities must follow the actual directive lookups, including nested CMS blocks.
 */
#[AppArea('frontend')]
class VariableCacheTest extends TestCase
{
    #[DataFixture('Magento/Variable/_files/variable.php')]
    #[DataFixture(BlockFixture::class, [
        'identifier' => 'variable_block',
        'content' => '{{customVar code="variable_code"}}'
    ])]
    public function testNestedBlockAndRepeatedVariableAreTrackedOncePerPage(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $storeId = $objectManager->get(StoreManagerInterface::class)->getStore()->getId();
        $variable = $objectManager->create(Variable::class)->loadByCode('variable_code');
        $tag = 'custom_var_' . $variable->getId();
        $layout = $objectManager->get(LayoutInterface::class);
        $model = $objectManager->create(PageModel::class)->setId(123);
        $model->setContent('{{block class="Magento\Cms\Block\BlockByIdentifier" identifier="variable_block"}}');
        $page = $layout->createBlock(Page::class)->setPage($model);

        self::assertSame('HTML Value', $page->toHtml());
        self::assertContains($tag, $page->getIdentities());
        self::assertContains($tag . '_' . $storeId, $page->getIdentities());
        self::assertContains($tag . '_0', $page->getIdentities());

        $model->setContent('{{customVar code=variable_code}} {{customvar code="variable_code"}}');
        self::assertSame('HTML Value HTML Value', $page->toHtml());
        self::assertSame(1, array_count_values($page->getIdentities())[$tag]);

        $model->setContent('Unrelated');
        self::assertSame('Unrelated', $page->toHtml());
        self::assertSame([PageModel::CACHE_TAG . '_123'], $page->getIdentities());
    }

    #[Cache(AbstractBlock::CACHE_GROUP, true)]
    #[DataFixture('Magento/Variable/_files/variable.php')]
    public function testPageInheritsIdentitiesFromWarmBlockHtml(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $layout = $objectManager->get(LayoutInterface::class);
        $variable = $objectManager->create(Variable::class)->loadByCode('variable_code');
        $tag = 'custom_var_' . $variable->getId();
        $model = $objectManager->create(PageModel::class)->setId(123);
        $model->setContent('Content {{customVar code=variable_code}}');
        $key = 'variable_cache_test_' . $variable->getId();
        $create = static fn () => $layout->createBlock(Page::class)
            ->setPage($model)
            ->setCacheLifetime(600)
            ->setCacheKey($key);

        $block = $create();
        $cache = $objectManager->get(BlockCache::class);
        $cache->remove($block->getCacheKey());
        try {
            self::assertSame('Content HTML Value', $block->toHtml());
            self::assertContains($tag, $block->getIdentities());

            $model->setContent('Should not be rendered');
            $cached = $create();
            [$html, $parentTags] = $objectManager->get(CacheTagCollector::class)->collect($cached->toHtml(...));
            self::assertSame('Content HTML Value', $html);
            self::assertSame($block->getIdentities(), $cached->getIdentities());
            self::assertContains($tag, $parentTags);
            self::assertNotSame(AbstractBlock::CUSTOM_CACHE_KEY_PREFIX . $key, $cached->getCacheKey());
        } finally {
            $cache->remove($block->getCacheKey());
        }
    }

    public function testMissingVariableCanBeCreatedLater(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $model = $objectManager->create(PageModel::class)->setId(123);
        $model->setContent('Before{{customVar code="not_yet_created"}}After');
        $page = $objectManager->get(LayoutInterface::class)->createBlock(Page::class)->setPage($model);
        self::assertSame('BeforeAfter', $page->toHtml());
        self::assertContains('custom_var_missing', $page->getIdentities());
    }
}
