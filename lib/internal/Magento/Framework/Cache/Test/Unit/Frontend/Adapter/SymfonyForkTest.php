<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Cache\Test\Unit\Frontend\Adapter;

use Magento\Framework\Cache\Frontend\Adapter\Symfony;
use Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapters\TagAdapterInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * Unit test for the Symfony cache frontend adapter in a forked process
 */
class SymfonyForkTest extends TestCase
{
    /**
     * A forked process must not keep the tag adapter that is bound to the connection of its parent
     */
    public function testTagAdapterIsRebuiltForNewPoolAfterFork(): void
    {
        $parentAdapter = $this->createMock(TagAdapterInterface::class);
        $parentAdapter->expects($this->never())->method('onRemove');
        $childAdapter = $this->createMock(TagAdapterInterface::class);
        $childAdapter->expects($this->exactly(2))->method('onRemove');

        $pools = [];
        $adapterPools = [];
        $frontend = new Symfony(
            static function () use (&$pools) {
                return $pools[] = new ArrayAdapter();
            },
            $parentAdapter,
            adapterFactory: static function ($pool) use (&$adapterPools, $childAdapter) {
                $adapterPools[] = $pool;
                return $childAdapter;
            }
        );

        // A process ID other than the current one is what a child sees after a fork
        (new \ReflectionProperty($frontend, 'pid'))->setValue($frontend, -1);
        $frontend->remove('some_id');
        $frontend->remove('other_id');

        $this->assertCount(2, $pools);
        $this->assertSame([$pools[1]], $adapterPools);
    }
}
