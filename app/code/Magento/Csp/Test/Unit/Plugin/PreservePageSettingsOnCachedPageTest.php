<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Csp\Test\Unit\Plugin;

use Magento\Csp\Api\CspAwareActionInterface;
use Magento\Csp\Api\PolicyCollectorInterface;
use Magento\Csp\Model\CachedPage;
use Magento\Csp\Model\Collector\ControllerCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Csp\Model\Policy\FlagPolicy;
use Magento\Csp\Model\Policy\RenderedPolicy;
use Magento\Csp\Plugin\PreservePageSettingsOnCachedPage;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;

/**
 * Test for the plugin that keeps the page-specific CSP settings of cached pages.
 */
class PreservePageSettingsOnCachedPageTest extends TestCase
{
    /**
     * The configuration must stay live, so only the action name is stored for most pages.
     *
     * @return void
     */
    public function testActionNameIsRestoredOnCacheHit(): void
    {
        $cachedPage = $this->cacheAndLoad(new ControllerCollector());

        $this->assertSame('cms_index_index', $cachedPage->getFullActionName());
        $this->assertNull($cachedPage->getPolicies());
    }

    /**
     * The policies must be stored if the controller modifies them, because it doesn't run on a cache hit.
     *
     * @return void
     */
    public function testControllerPoliciesAreRestoredOnCacheHit(): void
    {
        $controllerCollector = new ControllerCollector();
        $controllerCollector->setCurrentActionInstance($this->createStub(CspAwareActionInterface::class));

        $cachedPage = $this->cacheAndLoad($controllerCollector);

        $this->assertSame('cms_index_index', $cachedPage->getFullActionName());
        $this->assertEquals(
            [
                new RenderedPolicy('script-src', "https://a.test 'self'"),
                new RenderedPolicy('upgrade-insecure-requests', ''),
            ],
            $cachedPage->getPolicies()
        );
    }

    /**
     * A cache miss, and a page cached without the settings, must be passed on unchanged.
     *
     * @return void
     */
    public function testLoadWithoutStoredPage(): void
    {
        $kernel = $this->createStub(Kernel::class);
        $cachedPage = new CachedPage();
        $plugin = $this->createPlugin(new ControllerCollector(), $cachedPage);
        $response = $this->createResponse();

        $this->assertFalse($plugin->afterLoad($kernel, false));
        $this->assertSame($response, $plugin->afterLoad($kernel, $response));
        $this->assertNull($cachedPage->getFullActionName());
    }

    /**
     * Cache a response, load it in a new request and check that the browser never sees the stored page.
     *
     * @param ControllerCollector $controllerCollector
     * @return CachedPage
     */
    private function cacheAndLoad(ControllerCollector $controllerCollector): CachedPage
    {
        $kernel = $this->createStub(Kernel::class);
        $response = $this->createResponse();
        $response->setHeader('X-Other', 'value');
        $plugin = $this->createPlugin($controllerCollector, new CachedPage());

        $plugin->beforeProcess($kernel, $response);
        $cached = $this->createResponse();
        foreach ($response->getHeaders()->toArray() as $name => $value) {
            $cached->setHeader($name, $value, true);
        }
        $plugin->afterProcess($kernel, null, $response);
        $this->assertSame(['X-Other' => 'value'], $response->getHeaders()->toArray());

        $cachedPage = new CachedPage();
        $result = $this->createPlugin(new ControllerCollector(), $cachedPage)->afterLoad($kernel, $cached);
        $this->assertSame($cached, $result);
        $this->assertSame(['X-Other' => 'value'], $result->getHeaders()->toArray());

        return $cachedPage;
    }

    /**
     * Create the plugin.
     *
     * @param ControllerCollector $controllerCollector
     * @param CachedPage $cachedPage
     * @return PreservePageSettingsOnCachedPage
     */
    private function createPlugin(
        ControllerCollector $controllerCollector,
        CachedPage $cachedPage
    ): PreservePageSettingsOnCachedPage {
        $request = $this->createStub(HttpRequest::class);
        $request->method('getFullActionName')->willReturn('cms_index_index');
        $policyCollector = $this->createStub(PolicyCollectorInterface::class);
        $policyCollector->method('collect')->willReturn([
            new FetchPolicy('script-src', false, ['https://a.test'], [], true),
            new FlagPolicy('upgrade-insecure-requests'),
        ]);

        return new PreservePageSettingsOnCachedPage(
            $request,
            $controllerCollector,
            $policyCollector,
            $cachedPage,
            new Json()
        );
    }

    /**
     * Create an empty response.
     *
     * @return HttpResponse
     */
    private function createResponse(): HttpResponse
    {
        return (new ObjectManager($this))->getObject(HttpResponse::class);
    }
}
