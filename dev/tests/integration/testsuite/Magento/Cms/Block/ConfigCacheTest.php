<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Cms\Block;

use Magento\Cms\Model\Page as PageModel;
use Magento\Framework\App\Cache\Type\Block as BlockCache;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\View\LayoutInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Cache;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Variable\Model\Variable\CacheTagCollector;
use PHPUnit\Framework\TestCase;

/**
 * CMS directives carry the same store dependencies on a cache hit as on a miss.
 */
#[AppArea('frontend')]
#[AppIsolation(true)]
class ConfigCacheTest extends TestCase
{
    private const PATH = 'trans_email/ident_sales/name';

    #[Cache(BlockCache::TYPE_IDENTIFIER, true)]
    #[Config(self::PATH, 'Example sender', 'store', 'default')]
    public function testWarmBlockPassesOnlyAllowedLookupsToItsParent(): void
    {
        $om = Bootstrap::getObjectManager();
        $deployment = $om->create(DeploymentConfig::class, [
            'overrideData' => ['cache' => ['cms_config_tags' => true]]
        ]);
        $collector = new CacheTagCollector($deployment);
        $om->addSharedInstance($collector, CacheTagCollector::class);
        $storeId = (int)$om->get(StoreManagerInterface::class)->getStore()->getId();
        $tag = $collector->getConfigTag(self::PATH, $storeId);
        $page = $om->create(PageModel::class)->setId(123);
        $page->setContent(
            '{{config path="trans_email/ident_sales/name"}} {{config path=trans_email/ident_sales/name}}'
            . '{{config path="admin/security/session_lifetime"}}'
        );

        $create = static fn () => $om->get(LayoutInterface::class)->createBlock(Page::class)
            ->setPage($page)
            ->setCacheLifetime(600)
            ->setCacheKey('cms_config_directive_test');
        $block = $create();
        $cache = $om->get(BlockCache::class);
        $cache->remove($block->getCacheKey());
        try {
            self::assertSame('Example sender Example sender', $block->toHtml());
            self::assertSame([PageModel::CACHE_TAG . '_123', $tag], $block->getIdentities());
            self::assertStringNotContainsString('trans_email', $tag);
            self::assertStringNotContainsString('Example sender', $tag);
            self::assertNotSame($tag, $collector->getConfigTag(self::PATH, $storeId + 1));
            $page->setContent('Fresh render');
            $cached = $create();
            [$html, $tags] = $collector->collect($cached->toHtml(...));
            self::assertSame('Example sender Example sender', $html);
            self::assertSame([$tag], $tags);
            self::assertSame($block->getIdentities(), $cached->getIdentities());
        } finally {
            $cache->remove($block->getCacheKey());
        }
    }

    public function testDisabledByDefault(): void
    {
        $om = Bootstrap::getObjectManager();
        $model = $om->create(PageModel::class)->setId(123)
            ->setContent('{{config path="trans_email/ident_sales/name"}}');
        $block = $om->get(LayoutInterface::class)->createBlock(Page::class)->setPage($model);
        $block->toHtml();
        self::assertSame([PageModel::CACHE_TAG . '_123'], $block->getIdentities());
    }
}
