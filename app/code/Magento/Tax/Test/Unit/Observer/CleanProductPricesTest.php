<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Tax\Test\Unit\Observer;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Event;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Indexer\CacheContext;
use Magento\Framework\Indexer\CacheContextFactory;
use Magento\Tax\Model\Calculation\Rate;
use Magento\Tax\Model\ProductPriceCache;
use Magento\Tax\Model\ResourceModel\Calculation\Rate as RateResource;
use Magento\Tax\Observer\CleanProductPrices;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CleanProductPricesTest extends TestCase
{
    /**
     * Verify blocks and page caches are cleaned only after commit.
     */
    public function testRateChangeWaitsForCommit(): void
    {
        $resource = $this->createMock(RateResource::class);
        $rate = $this->createStub(Rate::class);
        $rate->method('getId')->willReturn(7);
        $resource->expects(self::once())->method('isInRule')->with(7)->willReturn([7]);
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('getTransactionLevel')->willReturn(1);
        $resource->method('getConnection')->willReturn($connection);
        $callback = null;
        $resource->expects(self::once())->method('addCommitCallback')->willReturnCallback(
            static function (callable $clean) use (&$callback): void {
                $callback = $clean;
            }
        );
        $cache = $this->createMock(CacheInterface::class);
        $events = $this->createMock(ManagerInterface::class);
        $factory = $this->createStub(CacheContextFactory::class);
        $context = new CacheContext();
        $factory->method('create')->willReturn($context);
        $observer = new CleanProductPrices(new ProductPriceCache($resource, $cache, $cache, $factory, $events));
        $observer->execute(new Observer(['event' => new Event(['rate' => $rate])]));
        self::assertSame([], $context->getIdentities());
        $cache->expects(self::once())->method('clean')->with([Product::CACHE_TAG]);
        $events->expects(self::once())->method('dispatch')->with('clean_cache_by_tags', ['object' => $context]);
        $callback();
        self::assertSame([Product::CACHE_TAG], $context->getIdentities());
    }

    /**
     * @param array $data
     * @param bool $clean
     */
    #[DataProvider('changes')]
    public function testChangesOutsideTransactions(array $data, bool $clean): void
    {
        $resource = $this->createStub(RateResource::class);
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('getTransactionLevel')->willReturn(0);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('isInRule')->willReturn([]);
        if (isset($data['rate'])) {
            $data['rate'] = $this->createStub(Rate::class);
        }
        $cache = $this->createMock(CacheInterface::class);
        $events = $this->createMock(ManagerInterface::class);
        $factory = $this->createStub(CacheContextFactory::class);
        $factory->method('create')->willReturn(new CacheContext());
        $cache->expects($clean ? self::once() : self::never())->method('clean')->with([Product::CACHE_TAG]);
        $events->expects($clean ? self::once() : self::never())->method('dispatch')->with('clean_cache_by_tags');
        $observer = new CleanProductPrices(new ProductPriceCache($resource, $cache, $cache, $factory, $events));
        $observer->execute(new Observer(['event' => new Event($data)]));
    }

    /**
     * @return array
     */
    public static function changes(): array
    {
        return [
            'rule' => [[], true],
            'unused rate' => [['rate' => true], false],
            'display' => [['changed_paths' => ['tax/display/type']], true],
            'destination' => [['changed_paths' => ['tax/defaults/region']], true],
            'cart only' => [['changed_paths' => ['tax/cart_display/price']], false],
            'fixed product tax' => [['changed_paths' => ['tax/weee/enable']], true],
            'fixed product tax in listings' => [['changed_paths' => ['tax/weee/display_list']], true],
            'fixed product tax in emails' => [['changed_paths' => ['tax/weee/display_email']], false],
            'unchanged' => [['changed_paths' => []], false],
        ];
    }
}
