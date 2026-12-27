<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Wishlist\Model;

use Magento\Catalog\Model\Product\Wishlist\EmptyWishlist;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Check the wish list implementations selected by the legacy factory.
 */
class OptionalWishlistTest extends TestCase
{
    public function testConfiguredFactory(): void
    {
        self::assertInstanceOf(Wishlist::class, Bootstrap::getObjectManager()->get(WishlistFactory::class)->create());
    }

    public function testUnavailableWishlist(): void
    {
        $empty = Bootstrap::getObjectManager()->get(EmptyWishlist::class);
        self::assertCount(0, $empty->getWishlist()->getItemCollection());
    }
}
