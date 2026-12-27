<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\App\Test\Unit\Cache;

use Magento\Framework\App\Cache\InstanceFactory;
use Magento\Framework\App\Cache\InvalidationCollector;
use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\Cache\TypeList;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Cache\ConfigInterface;
use Magento\Framework\Cache\FrontendInterface;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\TestCase;

/**
 * Recording must not delay writes or hide the flags from plugins that inspect them immediately.
 */
class InvalidationCollectorTest extends TestCase
{
    public function testCollectsOnceWithoutChangingLegacyWrites(): void
    {
        $collector = new InvalidationCollector();
        $cache = $this->createMock(CacheInterface::class);
        $pending = '{"config":1}';
        $cache->expects(self::exactly(4))->method('load')
            ->with(TypeList::INVALIDATED_TYPES)
            ->willReturnCallback(static function () use (&$pending) {
                return $pending;
            });
        $cache->expects(self::exactly(4))->method('save')
            ->willReturnCallback(static function (string $data, string $key) use (&$pending): bool {
                self::assertSame(TypeList::INVALIDATED_TYPES, $key);
                $pending = $data;
                return true;
            });
        $cache->expects(self::never())->method('clean');
        $config = $this->createStub(ConfigInterface::class);
        $config->method('getType')->willReturn(['instance' => 'example']);
        $frontend = $this->createMock(FrontendInterface::class);
        $frontend->expects(self::once())->method('clean')->willReturn(true);
        $factory = $this->createMock(InstanceFactory::class);
        $factory->expects(self::once())->method('get')->with('example')->willReturn($frontend);
        $list = new TypeList(
            $config,
            $this->createStub(StateInterface::class),
            $factory,
            $cache,
            new Json(),
            $collector
        );

        $collector->start();
        $list->invalidate(['config', 'block_html', 'block_html']);
        self::assertSame('{"config":1,"block_html":1}', $pending);
        $list->invalidate('block_html');
        $list->cleanType('config');
        self::assertSame('{"block_html":1}', $pending);
        $list->invalidate('extension');
        self::assertSame('{"block_html":1,"extension":1}', $pending);
        self::assertSame([
            'config' => ['requests' => 1, 'pending' => true, 'cleaned' => true],
            'block_html' => ['requests' => 3, 'pending' => false, 'cleaned' => false],
            'extension' => ['requests' => 1, 'pending' => false, 'cleaned' => false],
        ], $collector->finish());
        self::assertSame([], $collector->finish());
    }

    public function testExplicitCleanThenNewInvalidationAndRequestIsolation(): void
    {
        $collector = new InvalidationCollector();
        $collector->record(['outside'], []);
        $collector->start();
        $collector->record(['config'], ['config' => 1]);
        $collector->cleaned('config');
        $collector->start();
        $collector->record(['config'], []);
        self::assertSame([
            'config' => ['requests' => 2, 'pending' => false, 'cleaned' => false],
        ], $collector->finish());
        $collector->start();
        $collector->record(['abandoned'], []);
        $collector->_resetState();
        $collector->start();
        self::assertSame([], $collector->finish());
    }
}
