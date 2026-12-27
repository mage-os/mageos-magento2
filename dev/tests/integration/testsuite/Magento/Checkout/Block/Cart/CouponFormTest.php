<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Checkout\Block\Cart;

use Magento\Captcha\Block\Captcha;
use Magento\Framework\App\Route\OptionalRoutes;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * The optional coupon controller and the cart form must be available together.
 */
class CouponFormTest extends TestCase
{
    #[AppIsolation(true)]
    #[AppArea('frontend')]
    public function testCouponRouteWithOriginalConstructor(): void
    {
        $manager = Bootstrap::getObjectManager();
        $block = new Coupon(
            $manager->get(\Magento\Framework\View\Element\Template\Context::class),
            $manager->get(\Magento\Customer\Model\Session::class),
            $manager->get(\Magento\Checkout\Model\Session::class)
        );
        self::assertStringContainsString('/checkout/cart/couponPost', $block->getCouponPostUrl());
    }

    #[AppIsolation(true)]
    #[AppArea('frontend')]
    public function testFormWithCartPriceRules(): void
    {
        $layout = Bootstrap::getObjectManager()->create(LayoutInterface::class);
        $block = $layout->createBlock(Coupon::class, '', ['data' => ['custom_attribute' => 'example']]);
        self::assertStringContainsString('/checkout/cart/couponPost', $block->getCouponPostUrl());
        self::assertInstanceOf(Captcha::class, $block->getChildBlock('captcha'));
    }

    #[AppIsolation(true)]
    #[AppArea('frontend')]
    public function testFormWithoutCouponRoute(): void
    {
        $block = Bootstrap::getObjectManager()->create(Coupon::class, ['optionalRoutes' => new OptionalRoutes()]);
        self::assertSame('', $block->getCouponPostUrl());
        self::assertSame('', $block->toHtml());
    }
}
