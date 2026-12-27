<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CatalogSearch\Test\Unit\Model\Search;

use Magento\CatalogSearch\Model\Search\ItemCollectionProvider;
use Magento\Framework\Data\Collection;
use Magento\Framework\Exception\RuntimeException;
use Magento\Framework\Search\EngineResolverInterface;
use PHPUnit\Framework\TestCase;

class ItemCollectionProviderTest extends TestCase
{
    public function testConfiguredFactoryWins(): void
    {
        $collection = $this->createStub(Collection::class);
        $provider = $this->provider(['custom' => $this->factory($collection), 'default' => new \stdClass()]);
        self::assertSame($collection, $provider->getCollection());
    }

    public function testUsesDefaultFactoryForUnknownEngine(): void
    {
        $collection = $this->createStub(Collection::class);
        $provider = $this->provider(['default' => $this->factory($collection)]);
        self::assertSame($collection, $provider->getCollection());
    }

    public function testPreservesExistingDefaultCollection(): void
    {
        $collection = $this->createStub(Collection::class);
        self::assertSame($collection, $this->provider(['default' => $collection])->getCollection());
    }

    public function testNoFactoryInstalled(): void
    {
        $this->expectException(RuntimeException::class);
        $this->provider([])->getCollection();
    }

    /**
     * @param Collection $collection
     * @return object
     */
    private function factory(Collection $collection): object
    {
        return new class ($collection) {
            public function __construct(private Collection $collection)
            {
            }

            public function create(): Collection
            {
                return $this->collection;
            }
        };
    }

    /**
     * @param array $factories
     * @return ItemCollectionProvider
     */
    private function provider(array $factories): ItemCollectionProvider
    {
        $resolver = $this->createMock(EngineResolverInterface::class);
        $resolver->expects(self::once())->method('getCurrentSearchEngine')->willReturn('custom');
        return new ItemCollectionProvider($resolver, $factories);
    }
}
