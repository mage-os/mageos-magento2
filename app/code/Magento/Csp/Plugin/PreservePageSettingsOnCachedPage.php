<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Csp\Plugin;

use Magento\Csp\Api\PolicyCollectorInterface;
use Magento\Csp\Model\CachedPage;
use Magento\Csp\Model\Collector\ControllerCollector;
use Magento\Csp\Model\Policy\RenderedPolicy;
use Magento\Csp\Model\Policy\SimplePolicyInterface;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * Keeps the page-specific CSP settings of pages in the built-in full page cache.
 *
 * The full action name is stored with every page, so the current configuration of the page applies on a cache hit.
 * The policies are only stored if the controller modifies them, because it doesn't run on a cache hit.
 */
class PreservePageSettingsOnCachedPage
{
    /**
     * Only exists inside of the cache, never sent to the browser.
     */
    private const HEADER = 'X-Magento-Csp-Page';

    /**
     * @param HttpRequest $request
     * @param ControllerCollector $controllerCollector
     * @param PolicyCollectorInterface $policyCollector
     * @param CachedPage $cachedPage
     * @param Json $serializer
     */
    public function __construct(
        private readonly HttpRequest $request,
        private readonly ControllerCollector $controllerCollector,
        private readonly PolicyCollectorInterface $policyCollector,
        private readonly CachedPage $cachedPage,
        private readonly Json $serializer
    ) {
    }

    /**
     * Add the page to the response that is about to be cached.
     *
     * @param Kernel $subject
     * @param HttpResponse $response
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeProcess(Kernel $subject, HttpResponse $response): void
    {
        $page = ['action' => $this->request->getFullActionName()];
        if ($this->controllerCollector->hasCurrentActionInstance()) {
            $page['policies'] = [];
            foreach ($this->policyCollector->collect() as $policy) {
                if ($policy instanceof SimplePolicyInterface) {
                    $page['policies'][$policy->getId()] = $policy->getValue();
                }
            }
        }
        $response->setHeader(self::HEADER, $this->serializer->serialize($page), true);
    }

    /**
     * Remove the page from the response that is sent to the browser.
     *
     * @param Kernel $subject
     * @param mixed $result
     * @param HttpResponse $response
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterProcess(Kernel $subject, $result, HttpResponse $response): void
    {
        $response->clearHeader(self::HEADER);
    }

    /**
     * Restore the page of a cached response.
     *
     * @param Kernel $subject
     * @param HttpResponse|false $result
     * @return HttpResponse|false
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterLoad(Kernel $subject, $result)
    {
        $header = $result ? $result->getHeader(self::HEADER) : false;
        if ($header) {
            $page = $this->serializer->unserialize($header->getFieldValue());
            $policies = null;
            if (isset($page['policies'])) {
                $policies = [];
                foreach ($page['policies'] as $id => $value) {
                    $policies[] = new RenderedPolicy($id, $value);
                }
            }
            $this->cachedPage->set($page['action'], $policies);
            $result->clearHeader(self::HEADER);
        }

        return $result;
    }
}
