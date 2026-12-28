<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Sales\Test\Unit\Model\AdminOrder;

use Magento\Framework\DataObject;
use Magento\Framework\DataObject\Factory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Model\AdminOrder\WishlistProvider;
use PHPUnit\Framework\TestCase;

/**
 * Only expose the wish list sidebar when both models are available.
 */
class WishlistProviderTest extends TestCase
{
    public function testMissingFactories(): void
    {
        $provider = new WishlistProvider();
        self::assertFalse($provider->isAvailable());
        $this->expectException(LocalizedException::class);
        $provider->createItem();
    }

    public function testIncompleteProvider(): void
    {
        $provider = new WishlistProvider(['wishlist' => $this->createStub(Factory::class)]);
        self::assertFalse($provider->isAvailable());
        $this->expectException(LocalizedException::class);
        $provider->createWishlist();
    }

    public function testConfiguredFactories(): void
    {
        $wishlist = new DataObject();
        $item = new DataObject();
        $wishlistFactory = $this->createMock(Factory::class);
        $wishlistFactory->expects(self::once())->method('create')->willReturn($wishlist);
        $itemFactory = $this->createMock(Factory::class);
        $itemFactory->expects(self::once())->method('create')->willReturn($item);
        $provider = new WishlistProvider(['wishlist' => $wishlistFactory, 'item' => $itemFactory]);
        self::assertTrue($provider->isAvailable());
        self::assertSame($wishlist, $provider->createWishlist());
        self::assertSame($item, $provider->createItem());
    }
}
