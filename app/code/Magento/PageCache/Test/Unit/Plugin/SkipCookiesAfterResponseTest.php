<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\PageCache\Test\Unit\Plugin;

use Magento\Framework\Stdlib\CookieManagerInterface;
use Magento\PageCache\Plugin\SkipCookiesAfterResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SkipCookiesAfterResponseTest extends TestCase
{
    /**
     * @param string $method
     */
    #[DataProvider('getMethods')]
    public function testCookiesAreOnlySkippedDuringARebuild(string $method): void
    {
        $plugin = new SkipCookiesAfterResponse();
        $cookieManager = $this->createStub(CookieManagerInterface::class);
        $calls = [];
        $proceed = function (string $name) use (&$calls): void {
            $calls[] = $name;
        };

        $plugin->$method($cookieManager, $proceed, 'before', null);
        $plugin->setSkip(true);
        $plugin->$method($cookieManager, $proceed, 'during', null);
        $plugin->setSkip(false);
        $plugin->$method($cookieManager, $proceed, 'after', null);

        $this->assertSame(['before', 'after'], $calls);
    }

    /**
     * @return array
     */
    public static function getMethods(): array
    {
        return [['aroundSetSensitiveCookie'], ['aroundSetPublicCookie'], ['aroundDeleteCookie']];
    }
}
