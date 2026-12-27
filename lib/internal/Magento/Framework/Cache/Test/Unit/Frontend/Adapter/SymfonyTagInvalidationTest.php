<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Cache\Test\Unit\Frontend\Adapter;

use Magento\Framework\Cache\CacheConstants;
use Magento\Framework\Cache\Frontend\Adapter\Symfony;
use Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapters\GenericTagAdapter;
use Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapters\TagAdapterInterface;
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
