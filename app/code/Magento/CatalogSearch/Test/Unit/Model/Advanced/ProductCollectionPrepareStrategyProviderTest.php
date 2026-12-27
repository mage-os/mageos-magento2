<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CatalogSearch\Test\Unit\Model\Advanced;

use Magento\CatalogSearch\Model\Advanced\ProductCollectionPrepareStrategyInterface;
use Magento\CatalogSearch\Model\Advanced\ProductCollectionPrepareStrategyProvider;
use Magento\Framework\Exception\RuntimeException;
use Magento\Framework\Search\EngineResolverInterface;
use PHPUnit\Framework\TestCase;

class ProductCollectionPrepareStrategyProviderTest extends TestCase
{
    public function testNoStrategyInstalled(): void
    {
        $resolver = $this->createStub(EngineResolverInterface::class);
        $provider = new ProductCollectionPrepareStrategyProvider($resolver, []);
        $this->expectException(RuntimeException::class);
        $provider->getStrategy();
    }

    public function testPrefersMatchingStrategyAndFallsBackToDefault(): void
    {
        $resolver = $this->createMock(EngineResolverInterface::class);
        $resolver->expects(self::exactly(2))->method('getCurrentSearchEngine')->willReturn('provider', 'other');
        $default = $this->createStub(ProductCollectionPrepareStrategyInterface::class);
        $custom = $this->createStub(ProductCollectionPrepareStrategyInterface::class);
        $provider = new ProductCollectionPrepareStrategyProvider($resolver, [
            'default' => $default,
            'provider' => $custom,
        ]);
        self::assertSame($custom, $provider->getStrategy());
        self::assertSame($default, $provider->getStrategy());
    }
}
