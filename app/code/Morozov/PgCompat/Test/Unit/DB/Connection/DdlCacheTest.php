<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\DB\Connection;

use Magento\Framework\Cache\FrontendInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Morozov\PgCompat\DB\Connection\DdlCache;
use PHPUnit\Framework\TestCase;

class DdlCacheTest extends TestCase
{
    /**
     * @var DdlCache
     */
    private DdlCache $cache;
    /**
     * @var SerializerInterface
     */
    private SerializerInterface $serializer;

    protected function setUp(): void
    {
        $this->serializer = $this->createMock(SerializerInterface::class);
        $this->serializer->method('serialize')->willReturnCallback('json_encode');
        $this->serializer->method('unserialize')->willReturnCallback(
            static fn ($data) => json_decode((string) $data, true)
        );
        $this->cache = new DdlCache($this->serializer);
    }

    public function testMemoryRoundTrip(): void
    {
        $this->cache->save('public.t', 1, ['a' => 1]);
        $this->assertSame(['a' => 1], $this->cache->load('public.t', 1));
    }

    public function testDisallowSkipsLoadAndSave(): void
    {
        $this->cache->disallow();
        $this->cache->save('public.t', 1, ['a' => 1]);
        $this->assertFalse($this->cache->load('public.t', 1));
        $this->cache->allow();
        $this->assertFalse($this->cache->load('public.t', 1));
    }

    public function testFrontendCacheMissThenHit(): void
    {
        $frontend = $this->createMock(FrontendInterface::class);
        $frontend->expects($this->once())->method('load')->willReturn('{"x":1}');
        $frontend->expects($this->once())->method('save')->with('{"y":2}', 'DB_PDO_PGSQL_DDL_public.t_2', [DdlCache::TAG]);
        $this->cache->setCacheAdapter($frontend);

        $this->assertEquals(['x' => 1], $this->cache->load('public.t', 2));
        $this->cache->save('public.t', 2, ['y' => 2]);
    }

    public function testResetTableRemovesKeys(): void
    {
        $frontend = $this->createMock(FrontendInterface::class);
        $frontend->expects($this->once())->method('remove')->with('DB_PDO_PGSQL_DDL_public.foo_1');
        $frontend->method('load')->willReturn(false);
        $this->cache->setCacheAdapter($frontend);
        $this->cache->save('public.foo', 1, ['a' => 1]);
        $this->cache->reset('foo', null, [1]);
        $this->assertFalse($this->cache->load('public.foo', 1));
    }

    public function testResetAllClearsMemoryAndFrontend(): void
    {
        $frontend = $this->createMock(FrontendInterface::class);
        $frontend->expects($this->once())->method('clean');
        $frontend->method('load')->willReturn(false);
        $this->cache->setCacheAdapter($frontend);
        $this->cache->save('public.foo', 1, ['a' => 1]);
        $this->cache->reset(null, null, []);
        $this->assertFalse($this->cache->load('public.foo', 1));
    }

    public function testResetDoesNothingWhenDisallowed(): void
    {
        $this->cache->save('public.foo', 1, ['a' => 1]);
        $this->cache->disallow();
        $this->cache->reset(null, null, []);
        $this->cache->allow();
        $this->assertSame(['a' => 1], $this->cache->load('public.foo', 1));
    }
}
