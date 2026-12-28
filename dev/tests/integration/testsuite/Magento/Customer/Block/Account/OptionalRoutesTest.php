<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Customer\Block\Account;

use Magento\Directory\Block\Data;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Layout data must not replace routes supplied by other modules.
 */
class OptionalRoutesTest extends TestCase
{
    #[AppIsolation(true)]
    #[AppArea('frontend')]
    public function testLayoutArgumentsPreserveRoutes(): void
    {
        $layout = Bootstrap::getObjectManager()->create(LayoutInterface::class);
        $args = ['data' => ['custom_attribute' => 'example']];
        $dashboard = $layout->createBlock(Dashboard::class, '', $args);
        $info = $layout->createBlock(Dashboard\Info::class, '', $args);
        $directory = $layout->createBlock(Data::class, '', $args);

        self::assertStringContainsString('/wishlist/', $dashboard->getWishlistUrl());
        self::assertStringContainsString('/newsletter/manage', $dashboard->getManageNewsletterUrl());
        self::assertSame($dashboard->getManageNewsletterUrl(), $info->getManageNewsletterUrl());
        self::assertStringContainsString('/directory/json/countryRegion', $directory->getLoadrRegionUrl());
    }
}
