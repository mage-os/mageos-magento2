<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Csp;

use Magento\Csp\Api\CspAwareActionInterface;
use Magento\Csp\Model\Collector\ControllerCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\Http;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\PageCache\Model\Cache\Type as PageCache;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Cache;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Test that page-specific CSP settings apply to a page from the built-in full page cache.
 */
#[AppArea('frontend')]
#[AppIsolation(true)]
#[Cache('full_page', true)]
#[Config('system/full_page_cache/caching_application', '1', 'store', 'default')]
class CachedPageSettingsTest extends TestCase
{
    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->cleanPageCache();
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->cleanPageCache();
    }

    /**
     * The mode and the policies configured for a page must apply on a cache hit.
     *
     * @return void
     */
    #[Config('csp/mode/storefront/report_only', '1', 'store', 'default')]
    #[Config('csp/mode/storefront_cms_index_index/report_only', '0', 'store', 'default')]
    #[Config('csp/policies/storefront_cms_index_index/scripts/hosts/page', 'https://page.test', 'store', 'default')]
    public function testPageConfigurationAppliesOnCacheHit(): void
    {
        $policy = $this->requestHomePage('MISS', 'Content-Security-Policy');
        $this->assertStringContainsString('https://page.test', $policy);

        $this->startNewRequest();

        $this->assertSame($policy, $this->requestHomePage('HIT', 'Content-Security-Policy'));
    }

    /**
     * The policies of a controller must apply on a cache hit, including the removal of policies.
     *
     * @return void
     */
    public function testControllerPoliciesApplyOnCacheHit(): void
    {
        $action = $this->createStub(CspAwareActionInterface::class);
        $action->method('modifyCsp')->willReturn([new FetchPolicy('img-src', false, ['https://controller.test'])]);
        $this->getControllerCollector()->setCurrentActionInstance($action);
        $policy = $this->requestHomePage('MISS', 'Content-Security-Policy-Report-Only');
        $this->assertSame('img-src https://controller.test;', $policy);

        $this->startNewRequest();

        $this->assertSame($policy, $this->requestHomePage('HIT', 'Content-Security-Policy-Report-Only'));
    }

    /**
     * Forget the page and its controller, as they are unknown at the start of a new PHP request.
     *
     * @return void
     */
    private function startNewRequest(): void
    {
        $request = Bootstrap::getObjectManager()->get(HttpRequest::class);
        $request->setRouteName(null)->setControllerName(null)->setActionName(null);
        $this->assertNotSame('cms_index_index', $request->getFullActionName());
        (new ReflectionProperty(ControllerCollector::class, 'controller'))
            ->setValue($this->getControllerCollector(), null);
    }

    /**
     * Request the home page.
     *
     * @param string $cacheResult
     * @param string $header
     * @return string The value of the CSP header
     */
    private function requestHomePage(string $cacheResult, string $header): string
    {
        $objectManager = Bootstrap::getObjectManager();
        $objectManager->get(HttpRequest::class)->setDispatched(false)->setRequestUri('/');
        // A cache hit returns another response object than the shared one.
        $response = $objectManager->create(Http::class)->launch();

        $this->assertSame($cacheResult, $response->getHeader('X-Magento-Cache-Debug')->getFieldValue());
        $this->assertFalse($response->getHeader('X-Magento-Csp-Page'));
        $this->assertNotFalse($response->getHeader($header), $header . ' is missing.');

        return $response->getHeader($header)->getFieldValue();
    }

    /**
     * Remove the home page from the full page cache.
     *
     * @return void
     */
    private function cleanPageCache(): void
    {
        Bootstrap::getObjectManager()->get(PageCache::class)->clean();
    }

    /**
     * Get the shared collector for policies of the controller.
     *
     * @return ControllerCollector
     */
    private function getControllerCollector(): ControllerCollector
    {
        return Bootstrap::getObjectManager()->get(ControllerCollector::class);
    }
}
