<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Cache\Test\Unit\Frontend\Adapter;

use Magento\Framework\Cache\CacheConstants;
use Magento\Framework\Cache\Frontend\Adapter\PreloadingSymfonyAdapter;
use Magento\Framework\Cache\Frontend\Adapter\Symfony;
use Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapters\GenericTagAdapter;
use Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapters\TagAdapterInterface;
use Magento\Framework\Cache\Frontend\Decorator\Bare;
use Magento\Framework\Cache\Frontend\Decorator\TagScope;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

/**
 * Tag invalidation through the Symfony frontend.
 */
class SymfonyTagInvalidationTest extends TestCase
{
    /**
     * Indexed adapters still process the normalized tags in a single batch.
     */
    public function testMatchingAnyTagUsesIndexWhenAvailable(): void
    {
        $pool = new TagAwareAdapter(new ArrayAdapter());
        $index = $this->createMock(TagAdapterInterface::class);
        $index->expects(self::once())->method('getIdsMatchingAnyTags')
            ->with(['CMS__ALPHA', 'CMS__BETA'])->willReturn(['a', 'b']);
        $index->expects(self::once())->method('deleteByIds')->with(['a', 'b'])->willReturn(false);
        $frontend = new Symfony(static fn () => $pool, $index);
        $this->assertFalse($frontend->clean(CacheConstants::CLEANING_MODE_MATCHING_ANY_TAG, ['cms.alpha', 'cms.beta']));
    }

    /**
     * Matching any tag must invalidate individual tags, even when FPC also saves namespace tags.
     *
     * @param bool $isPageCache
     */
    #[DataProvider('genericPoolProvider')]
    public function testMatchingAnyTagUsesNativeTags(bool $isPageCache): void
    {
        $pool = new TagAwareAdapter(new ArrayAdapter());
        $frontend = new Symfony(static fn () => $pool, $isPageCache ? new GenericTagAdapter($pool, true) : null);
        $mode = CacheConstants::CLEANING_MODE_MATCHING_ANY_TAG;
        foreach (['cms.alpha', 'cms.beta', 'cms.gamma'] as $tag) {
            $this->assertTrue($frontend->save($tag, 'id_' . $tag, [$tag, 'shared']));
        }

        $this->assertTrue($frontend->clean($mode, []));
        $this->assertSame('cms.alpha', $frontend->load('id_cms.alpha'));
        $this->assertSame('cms.beta', $frontend->load('id_cms.beta'));
        $this->assertTrue($frontend->clean($mode, ['cms.alpha', 'cms.beta']));
        $this->assertFalse($frontend->load('id_cms.alpha'));
        $this->assertFalse($frontend->load('id_cms.beta'));
        $this->assertSame('cms.gamma', $frontend->load('id_cms.gamma'));
    }

    /**
     * @return array
     */
    public static function genericPoolProvider(): array
    {
        return ['default' => [false], 'page cache' => [true]];
    }

    /**
     * The frontend factory can repeat the global scope and cache types can add their own.
     *
     * @param bool $isPageCache
     */
    #[DataProvider('genericPoolProvider')]
    public function testMatchingAnyTagThroughDecorators(bool $isPageCache): void
    {
        $pool = new TagAwareAdapter(new ArrayAdapter());
        $frontend = new Symfony(static fn () => $pool, new GenericTagAdapter($pool, $isPageCache));
        $app = new TagScope(new TagScope($frontend, 'MAGE'), 'MAGE');
        $type = new TagScope($app, $isPageCache ? 'FPC' : 'custom_type');
        $sibling = new TagScope($app, 'other_type');
        $mode = CacheConstants::CLEANING_MODE_MATCHING_ANY_TAG;
        $tags = ['cms.alpha', 'shared', 'store', 'category', 'product'];
        $type->save('first', 'a', $tags);
        $type->save('second', 'b', ['cms.beta']);
        $type->save('control', 'c', ['shared']);
        $sibling->save('sibling', 'd', $tags);
        $frontend->save('outside', 'e', $tags);

        self::assertSame('first', $type->load('a'));
        self::assertTrue($type->clean($mode, ['cms.alpha', 'cms.beta']));
        self::assertFalse($type->load('a'));
        self::assertFalse($type->load('b'));
        self::assertSame('control', $type->load('c'));
        self::assertSame('sibling', $sibling->load('d'));
        self::assertSame('outside', $frontend->load('e'));

        self::assertTrue($app->clean($mode, ['cms.alpha']));
        self::assertFalse($sibling->load('d'));
        self::assertSame('control', $type->load('c'));
        self::assertSame('outside', $frontend->load('e'));
    }

    /**
     * A full clean on a scoped type is still limited to that type.
     */
    public function testCleanAllThroughDecorators(): void
    {
        $pool = new TagAwareAdapter(new ArrayAdapter());
        $frontend = new Symfony(static fn () => $pool, new GenericTagAdapter($pool, true));
        $app = new TagScope(new TagScope($frontend, 'MAGE'), 'MAGE');
        $page = new TagScope($app, 'FPC');
        $page->save('page', 'a', ['cms.alpha', 'shared', 'store', 'category', 'product']);
        $app->save('block', 'b', ['cms.alpha']);
        $frontend->save('outside', 'c', ['cms.alpha']);
        self::assertSame('page', $page->load('a'));
        self::assertTrue($page->clean());
        self::assertFalse($page->load('a'));
        self::assertSame('block', $app->load('b'));
        self::assertTrue($app->clean());
        self::assertFalse($app->load('b'));
        self::assertSame('outside', $frontend->load('c'));
    }

    /**
     * The frontend factory can insert a preloader between the global tag scopes.
     */
    public function testScopesSurvivePreloading(): void
    {
        $pool = new TagAwareAdapter(new ArrayAdapter());
        $frontend = new Symfony(static fn () => $pool);
        $preloader = new PreloadingSymfonyAdapter(new TagScope($frontend, 'MAGE'), ['page', 'other']);
        $app = new TagScope($preloader, 'MAGE');
        $page = new TagScope($app, 'FPC');
        $page->save('first', 'page', ['shared', 'product']);
        $page->save('second', 'other', ['product']);
        $app->save('block', 'block', ['shared']);

        self::assertSame('first', $page->load('page'));
        self::assertTrue($page->clean(CacheConstants::CLEANING_MODE_MATCHING_ANY_TAG, ['shared']));
        self::assertFalse($page->load('page'));
        self::assertSame('second', $page->load('other'));
        self::assertSame('block', $app->load('block'));
    }

    /**
     * Internal version keys must stay out of public metadata and survive transparent wrappers.
     */
    public function testCustomScopePreservesMetadata(): void
    {
        $pool = new TagAwareAdapter(new ArrayAdapter());
        $frontend = new Symfony(static fn () => $pool);
        $decorator = new class ($frontend) extends Bare {
            /**
             * @inheritDoc
             */
            public function save($data, $identifier, array $tags = [], $lifeTime = null)
            {
                return parent::save($data, $identifier, array_values(array_unique($tags)), $lifeTime);
            }

            /**
             * @inheritDoc
             */
            public function clean($mode = CacheConstants::CLEANING_MODE_ALL, array $tags = [])
            {
                return parent::clean($mode, array_values(array_unique($tags)));
            }
        };
        $app = new TagScope($decorator, 'custom.root');
        $type = new TagScope(new Bare($app), 'extension');
        $type->save('first', 'a', ['cms.alpha', 'another']);
        $type->save('second', 'b', ['cms.beta']);
        self::assertSame('first', $type->load('a'));
        self::assertSame(
            array_map(
                static fn ($tag) => Symfony::DEFAULT_CACHE_PREFIX . $tag,
                ['CMS__ALPHA', 'ANOTHER', 'EXTENSION', 'CUSTOM__ROOT']
            ),
            $frontend->getMetadatas('a')['tags']
        );
        self::assertFalse($type->clean(CacheConstants::CLEANING_MODE_MATCHING_ANY_TAG, []));
        self::assertSame('first', $type->load('a'));
        self::assertTrue($type->clean(CacheConstants::CLEANING_MODE_MATCHING_TAG, ['cms.alpha']));
        self::assertFalse($type->load('a'));
        self::assertSame('second', $type->load('b'));
        self::assertTrue($app->clean(CacheConstants::CLEANING_MODE_MATCHING_ANY_TAG, ['extension']));
        self::assertFalse($type->load('b'));
    }

    /**
     * A plain PSR-6 pool cannot invalidate tags and must never be cleared as a fallback.
     */
    public function testMatchingAnyTagReportsUnsupportedPool(): void
    {
        $pool = new ArrayAdapter();
        $frontend = new Symfony(static fn () => $pool);
        $this->assertTrue($frontend->save('value', 'some_id', ['tag']));
        $this->assertFalse($frontend->clean(CacheConstants::CLEANING_MODE_MATCHING_ANY_TAG, ['tag']));
        $this->assertSame('value', $frontend->load('some_id'));
    }
}
