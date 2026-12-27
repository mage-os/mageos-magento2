<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Tax\Test\Unit\Model;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Indexer\CacheContext;
use Magento\Framework\Indexer\CacheContextFactory;
use Magento\Tax\Model\ProductPriceCache;
use Magento\Tax\Model\ResourceModel\Calculation\Rate;
use PHPUnit\Framework\TestCase;

class ProductPriceCacheTest extends TestCase
{
    /**
     * Committed rows still need a refresh if a later row fails.
     */
    public function testPartialImportAndNextSave(): void
    {
        $prices = $this->createPriceCache(2);
        $failure = new \RuntimeException('Invalid country');
        try {
            $prices->batch(static function () use ($prices, $failure): void {
                $prices->invalidate(7);
                $prices->invalidate(8);
                throw $failure;
            });
            self::fail('Expected import failure');
        } catch (\RuntimeException $error) {
            self::assertSame($failure, $error);
        }
        $prices->invalidate(9);
    }

    /**
     * A nested import shares its caller's batch.
     */
    public function testBatch(): void
    {
        $prices = $this->createPriceCache(1);
        $prices->batch(static function () use ($prices): void {
            $prices->batch(static fn () => $prices->invalidate(7));
            $prices->invalidate(8);
        });
    }

    /**
     * Unassigned rates leave the caches warm.
     */
    public function testUnusedRates(): void
    {
        $prices = $this->createPriceCache(0);
        $prices->batch(static fn () => $prices->invalidate(1));
    }

    /**
     * @param int $count
     * @return ProductPriceCache
     */
    private function createPriceCache(int $count): ProductPriceCache
    {
        $resource = $this->createStub(Rate::class);
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('getTransactionLevel')->willReturn(0);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('isInRule')->willReturnCallback(static fn ($id) => $id === 1 ? [] : [$id]);
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects(self::exactly($count))->method('clean')->with([Product::CACHE_TAG]);
        $factory = $this->createStub(CacheContextFactory::class);
        $factory->method('create')->willReturnCallback(static fn () => new CacheContext());
        $events = $this->createMock(ManagerInterface::class);
        $events->expects(self::exactly($count))->method('dispatch')->with('clean_cache_by_tags');
        return new ProductPriceCache($resource, $cache, $factory, $events);
    }
}
