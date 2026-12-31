<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Variable\Test\Unit\Model\Variable;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Cache\FrontendInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Variable\Model\Config\CacheIdentity;
use Magento\Variable\Model\Variable\CacheInvalidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Split block storage must receive the same purge as the default frontend.
 */
class CacheInvalidatorTest extends TestCase
{
    #[DataProvider('frontends')]
    public function testOneCleanPerFrontendAndOneEvent(bool $shared): void
    {
        $frontend = $this->createStub(FrontendInterface::class);
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('getFrontend')->willReturn($frontend);
        $blockCache = $this->createMock(CacheInterface::class);
        $blockCache->method('getFrontend')->willReturn(
            $shared ? $frontend : $this->createStub(FrontendInterface::class)
        );
        $events = $this->createMock(ManagerInterface::class);
        $tags = ['cms_cfg_1_example', 'cms_cfg_2_example'];
        $identity = new CacheIdentity($tags);

        $cache->expects(self::once())->method('clean')->with($tags)->willReturn(true);
        $blockCache->expects(self::exactly($shared ? 0 : 1))->method('clean')->with($tags)->willReturn(true);
        $events->expects(self::once())->method('dispatch')->with('clean_cache_by_tags', ['object' => $identity]);

        $types = $this->createMock(TypeListInterface::class);
        $types->expects(self::never())->method('invalidate');
        (new CacheInvalidator($cache, $blockCache, $events, $types))->clean($identity);
    }

    public static function frontends(): array
    {
        return ['shared' => [true], 'separate' => [false]];
    }

    public function testNoTagsCannotFlushTheCache(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects(self::never())->method('clean');
        $events = $this->createMock(ManagerInterface::class);
        $events->expects(self::never())->method('dispatch');
        $types = $this->createStub(TypeListInterface::class);
        (new CacheInvalidator($cache, $cache, $events, $types))->clean(new CacheIdentity([]));
    }

    #[DataProvider('failures')]
    public function testFailuresKeepTheManualRecoveryPath(bool $throws): void
    {
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('getFrontend')->willReturn($this->createStub(FrontendInterface::class));
        $cache->method('clean')->willReturn($throws);
        $events = $this->createMock(ManagerInterface::class);
        $dispatch = $events->expects(self::once())->method('dispatch');
        if ($throws) {
            $dispatch->willThrowException(new \RuntimeException('Purge failed'));
            $this->expectException(\RuntimeException::class);
        }
        $types = $this->createMock(TypeListInterface::class);
        $types->method('getTypeLabels')->willReturn(['block_html' => 'Blocks', 'full_page' => 'Pages']);
        $types->expects(self::once())->method('invalidate')->with(['block_html', 'full_page']);
        (new CacheInvalidator($cache, $cache, $events, $types))->clean(new CacheIdentity(['cms_cfg_1_example']));
    }

    public static function failures(): array
    {
        return ['backend failure' => [false], 'observer exception' => [true]];
    }
}
