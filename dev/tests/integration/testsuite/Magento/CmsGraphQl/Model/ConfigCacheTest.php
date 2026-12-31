<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CmsGraphQl\Model;

use Magento\Cms\Test\Fixture\Block as BlockFixture;
use Magento\Cms\Test\Fixture\Page as PageFixture;
use Magento\CmsGraphQl\Model\Resolver\Block;
use Magento\CmsGraphQl\Model\Resolver\DataProvider;
use Magento\CmsGraphQl\Model\Resolver\Page;
use Magento\CmsUrlRewriteGraphQl\Model\Resolver\UrlRewrite\CmsUrlResolverIdentity;
use Magento\Framework\App\DeploymentConfig;
use Magento\GraphQlResolverCache\Model\Resolver\Result\TagResolver;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Variable\Model\Config\CacheIdentity;
use Magento\Variable\Model\Variable\CacheTagCollector;
use PHPUnit\Framework\TestCase;

/**
 * Both layers of GraphQL caching must retain dependencies, even when the setting is empty.
 */
#[AppArea('graphql')]
#[AppIsolation(true)]
class ConfigCacheTest extends TestCase
{
    private const PATH = 'general/store_information/hours';
    private const CONTENT = 'Open {{config path="general/store_information/hours"}}';

    #[DataFixture(PageFixture::class, ['identifier' => 'config_page', 'content' => self::CONTENT])]
    #[DataFixture(BlockFixture::class, ['identifier' => 'config_block', 'content' => self::CONTENT])]
    #[Config(self::PATH, '')]
    public function testPageRouteAndBlock(): void
    {
        $om = Bootstrap::getObjectManager();
        $deployment = $om->create(DeploymentConfig::class, [
            'overrideData' => ['cache' => ['cms_config_tags' => true]]
        ]);
        $collector = new CacheTagCollector($deployment);
        $om->addSharedInstance($collector, CacheTagCollector::class);
        $storeId = (int)$om->get(StoreManagerInterface::class)->getStore()->getId();
        $tag = $collector->getConfigTag(self::PATH, $storeId);
        $page = $om->get(DataProvider\Page::class)->getDataByPageIdentifier('config_page', $storeId);
        $block = $om->get(DataProvider\Block::class)->getBlockByIdentifier('config_block', $storeId);

        self::assertSame('Open ', $page['content']);
        self::assertSame('Open ', $block['content']);
        foreach ([Page\Identity::class, Page\ResolverCacheIdentity::class, CmsUrlResolverIdentity::class] as $class) {
            self::assertContains($tag, $om->get($class)->getIdentities($page));
        }
        foreach ([Block\Identity::class, Block\ResolverCacheIdentity::class] as $class) {
            self::assertContains($tag, $om->get($class)->getIdentities(['items' => [$block]]));
        }
        self::assertSame([$tag], $om->get(TagResolver::class)->getTags(new CacheIdentity([$tag])));
    }
}
