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
use Magento\GraphQlResolverCache\Model\Resolver\Result\TagResolver;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Variable\Model\Variable;
use Magento\Variable\Model\Variable\CacheIdentity;
use PHPUnit\Framework\TestCase;

/**
 * A resolver cache hit must still supply the dependencies for the response cache.
 */
#[AppArea('graphql')]
class VariableCacheTest extends TestCase
{
    #[DataFixture(PageFixture::class, [
        'identifier' => 'variable_page',
        'content' => '{{customVar code=variable_code}}'
    ])]
    #[DataFixture('Magento/Variable/_files/variable.php')]
    public function testPageAndRoute(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $storeId = (int)$objectManager->get(StoreManagerInterface::class)->getStore()->getId();
        $variable = $objectManager->create(Variable::class)->loadByCode('variable_code');
        $tag = 'custom_var_' . $variable->getId();
        $page = $objectManager->get(DataProvider\Page::class)->getDataByPageIdentifier('variable_page', $storeId);

        self::assertSame('HTML Value', $page['content']);
        self::assertContains($tag, $objectManager->get(Page\Identity::class)->getIdentities($page));
        self::assertContains($tag, $objectManager->get(CmsUrlResolverIdentity::class)->getIdentities($page));
        $resolverTags = $objectManager->get(Page\ResolverCacheIdentity::class)->getIdentities($page);
        self::assertContains($tag . '_0', $resolverTags);
        $invalidated = $objectManager->get(TagResolver::class)->getTags(new CacheIdentity($variable));
        self::assertSame([$tag . '_0'], $invalidated);
    }

    #[DataFixture(BlockFixture::class, [
        'identifier' => 'variable_block',
        'content' => '{{customVar code=variable_code}}'
    ])]
    #[DataFixture(BlockFixture::class, ['identifier' => 'plain_block', 'content' => 'Plain'])]
    #[DataFixture('Magento/Variable/_files/variable.php')]
    public function testBlocksDoNotLeakTagsAcrossRenders(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $storeId = (int)$objectManager->get(StoreManagerInterface::class)->getStore()->getId();
        $variable = $objectManager->create(Variable::class)->loadByCode('variable_code');
        $tag = 'custom_var_' . $variable->getId();
        $provider = $objectManager->get(DataProvider\Block::class);
        $block = $provider->getBlockByIdentifier('variable_block', $storeId);
        $plain = $provider->getBlockByIdentifier('plain_block', $storeId);

        self::assertSame('HTML Value', $block['content']);
        foreach ([Block\Identity::class, Block\ResolverCacheIdentity::class] as $class) {
            $identity = $objectManager->get($class);
            self::assertContains($tag, $identity->getIdentities(['items' => [$plain, $block]]));
            self::assertNotContains($tag, $identity->getIdentities(['items' => [$plain]]));
        }
    }
}
