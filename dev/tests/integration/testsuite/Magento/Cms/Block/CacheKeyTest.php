<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Cms\Block;

use Magento\Cms\Block\Widget\Block as Widget;
use Magento\Cms\Model\Page as PageModel;
use Magento\Cms\Test\Fixture\Block as BlockFixture;
use Magento\Framework\App\Cache\Type\Block as BlockCache;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Test\Fixture\Store;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Cache;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A layout position or a widget template can render different content on the next request.
 */
#[AppArea('frontend')]
#[Cache(BlockCache::TYPE_IDENTIFIER, true)]
class CacheKeyTest extends TestCase
{
    #[DataFixture(BlockFixture::class, ['identifier' => 'html_first', 'content' => 'First'], 'first')]
    #[DataFixture(BlockFixture::class, ['identifier' => 'html_second', 'content' => 'Second'], 'second')]
    #[DataProvider('blockTypes')]
    public function testDifferentContentInTheSamePosition(string $class): void
    {
        $om = Bootstrap::getObjectManager();
        $fixtures = DataFixtureStorageManager::getStorage();
        $cache = $om->get(BlockCache::class);
        $keys = [];
        try {
            foreach (['first', 'second', 'first'] as $name) {
                $fixture = $fixtures->get($name);
                $block = $this->createBlock($class, $fixture->getIdentifier(), (int)$fixture->getId());
                if ($block instanceof Page) {
                    $block->getPage()->setContent($fixture->getContent());
                }
                $key = $block->getCacheKey();
                if (!in_array($key, $keys, true)) {
                    $cache->remove($key);
                }
                $keys[$name] ??= $key;
                self::assertSame($keys[$name], $key);
                self::assertStringContainsString($fixture->getContent(), $block->toHtml());
                self::assertNotFalse($cache->load($key));
            }
            self::assertNotSame($keys['first'], $keys['second']);
        } finally {
            foreach ($keys as $key) {
                $cache->remove($key);
            }
        }
    }

    #[DataFixture(Store::class, ['code' => 'html_store'])]
    #[DataProvider('blockTypes')]
    public function testDifferentStoreViews(string $class): void
    {
        $stores = Bootstrap::getObjectManager()->get(StoreManagerInterface::class);
        $initial = $stores->getStore();
        $first = $this->createBlock($class, 'example', 22)->getCacheKey();
        try {
            $stores->setCurrentStore('html_store');
            self::assertNotSame($first, $this->createBlock($class, 'example', 22)->getCacheKey());
        } finally {
            $stores->setCurrentStore($initial);
        }
    }

    public function testWidgetStoreOverride(): void
    {
        $block = $this->createBlock(Widget::class, 'example', 22);
        $first = $block->setStoreId(1)->getCacheKey();
        self::assertNotSame($first, $block->setStoreId(2)->getCacheKey());
    }

    public static function blockTypes(): array
    {
        return [
            'identifier' => [BlockByIdentifier::class],
            'legacy block' => [Block::class],
            'static block widget' => [Widget::class],
            'page' => [Page::class],
        ];
    }

    private function createBlock(string $class, string $identifier, int $id): AbstractBlock
    {
        $om = Bootstrap::getObjectManager();
        $block = $om->create($class)->setNameInLayout('cms_cache_key_test')->setCacheLifetime(600);
        $block->setIdentifier($identifier)->setBlockId($id);
        if ($block instanceof Page) {
            $block->setPage($om->create(PageModel::class)->setId($id));
        } elseif ($block instanceof Widget) {
            $block->setTemplate('Magento_Cms::widget/static_block/default.phtml');
        }
        return $block;
    }
}
