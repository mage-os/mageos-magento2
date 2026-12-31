<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Csp;

use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Framework\App\Http;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Cache;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Test that the CSP header matches the HTML of a page from the built-in full page cache.
 */
#[AppArea('frontend')]
#[AppIsolation(true)]
class CachedPageTest extends TestCase
{
    /**
     * The nonce in the cached HTML must be allowed by the header of the cached response.
     *
     * @return void
     */
    #[Cache('full_page', true)]
    #[Config('system/full_page_cache/caching_application', '1', 'store', 'default')]
    #[Config('csp/mode/storefront/report_only', '0', 'store', 'default')]
    #[Config('csp/policies/storefront/scripts/inline', '0', 'store', 'default')]
    public function testNonceIsAllowedOnCacheHit(): void
    {
        $nonce = $this->requestHomePage('MISS');

        // A new PHP request starts without the policies that were added while the page was rendered.
        $collector = Bootstrap::getObjectManager()->get(DynamicCollector::class);
        $this->assertNotEmpty($collector->collect());
        (new ReflectionProperty(DynamicCollector::class, 'added'))->setValue($collector, []);

        $this->assertSame($nonce, $this->requestHomePage('HIT'));
    }

    /**
     * Request the home page and check that the header allows the nonce of the HTML.
     *
     * @param string $cacheResult
     * @return string The nonce
     */
    private function requestHomePage(string $cacheResult): string
    {
        $objectManager = Bootstrap::getObjectManager();
        $objectManager->get(HttpRequest::class)->setDispatched(false)->setRequestUri('/');
        // A cache hit returns another response object than the shared one.
        $response = $objectManager->create(Http::class)->launch();

        $this->assertSame($cacheResult, $response->getHeader('X-Magento-Cache-Debug')->getFieldValue());
        $this->assertFalse($response->getHeader('X-Magento-Csp-Dynamic-Policies'));
        $this->assertSame(1, preg_match('/<script[^>]* nonce="([^"]+)"/', $response->getContent(), $matches));
        $nonce = html_entity_decode($matches[1]);
        $this->assertStringContainsString(
            "'nonce-" . $nonce . "'",
            $response->getHeader('Content-Security-Policy')->getFieldValue()
        );

        return $nonce;
    }
}
