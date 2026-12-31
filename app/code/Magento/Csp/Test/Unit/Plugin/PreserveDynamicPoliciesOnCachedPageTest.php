<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Csp\Test\Unit\Plugin;

use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Collector\FetchPolicyMerger;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Csp\Model\Policy\FlagPolicy;
use Magento\Csp\Plugin\PreserveDynamicPoliciesOnCachedPage;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;

/**
 * Test for the plugin that keeps dynamic policies together with a cached page.
 */
class PreserveDynamicPoliciesOnCachedPageTest extends TestCase
{
    /**
     * @var Kernel
     */
    private Kernel $kernel;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->kernel = $this->createStub(Kernel::class);
    }

    /**
     * Every property of the policies must survive the cache, and the browser must not see the stored policies.
     *
     * @return void
     */
    public function testPoliciesAreRestoredOnCacheHit(): void
    {
        $policies = [
            new FetchPolicy('script-src', false, ['https://a.test'], ['blob'], true, true, true, ['n'], [], true, true),
            new FetchPolicy('style-src', false, [], [], false, false, false, [], ['aGFzaA==' => 'sha256']),
            new FetchPolicy('object-src', true),
        ];
        $response = $this->createResponse();
        $response->setHeader('X-Other', 'value');
        $plugin = $this->createPlugin($this->createCollector($policies));

        $plugin->beforeProcess($this->kernel, $response);
        $cached = $this->createResponse();
        foreach ($response->getHeaders()->toArray() as $name => $value) {
            $cached->setHeader($name, $value, true);
        }
        $plugin->afterProcess($this->kernel, null, $response);

        $this->assertSame(['X-Other' => 'value'], $response->getHeaders()->toArray());

        $collector = $this->createCollector();
        $result = $this->createPlugin($collector)->afterLoad($this->kernel, $cached);

        $this->assertSame($cached, $result);
        $this->assertSame(['X-Other' => 'value'], $result->getHeaders()->toArray());
        $this->assertEquals($policies, $collector->collect());
    }

    /**
     * Pages without dynamic fetch policies must be cached as before.
     *
     * @return void
     */
    public function testNothingIsStoredWithoutFetchPolicies(): void
    {
        $response = $this->createResponse();
        $collector = $this->createCollector([new FlagPolicy('upgrade-insecure-requests')]);

        $this->createPlugin($collector)->beforeProcess($this->kernel, $response);

        $this->assertSame([], $response->getHeaders()->toArray());
    }

    /**
     * A cache miss, and a page cached without policies, must be passed on unchanged.
     *
     * @return void
     */
    public function testLoadWithoutStoredPolicies(): void
    {
        $collector = $this->createCollector();
        $plugin = $this->createPlugin($collector);
        $response = $this->createResponse();

        $this->assertFalse($plugin->afterLoad($this->kernel, false));
        $this->assertSame($response, $plugin->afterLoad($this->kernel, $response));
        $this->assertSame([], $collector->collect());
    }

    /**
     * Create the plugin.
     *
     * @param DynamicCollector $collector
     * @return PreserveDynamicPoliciesOnCachedPage
     */
    private function createPlugin(DynamicCollector $collector): PreserveDynamicPoliciesOnCachedPage
    {
        return new PreserveDynamicPoliciesOnCachedPage($collector, new Json());
    }

    /**
     * Create a collector with policies.
     *
     * @param array $policies
     * @return DynamicCollector
     */
    private function createCollector(array $policies = []): DynamicCollector
    {
        $collector = new DynamicCollector(new FetchPolicyMerger());
        foreach ($policies as $policy) {
            $collector->add($policy);
        }

        return $collector;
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
