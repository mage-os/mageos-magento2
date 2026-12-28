<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Csp\Plugin;

use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * Keeps the policies added while a page was rendered together with the page in the built-in full page cache.
 *
 * The CSP header is rendered after the page has been cached, and nothing is rendered on a cache hit. Without these
 * policies the header would not allow the nonces, hashes and hosts that the cached HTML relies on.
 */
class PreserveDynamicPoliciesOnCachedPage
{
    /**
     * Only exists inside of the cache, never sent to the browser.
     */
    private const HEADER = 'X-Magento-Csp-Dynamic-Policies';

    /**
     * @param DynamicCollector $dynamicCollector
     * @param Json $serializer
     */
    public function __construct(
        private readonly DynamicCollector $dynamicCollector,
        private readonly Json $serializer
    ) {
    }

    /**
     * Add the policies to the response that is about to be cached.
     *
     * @param Kernel $subject
     * @param HttpResponse $response
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeProcess(Kernel $subject, HttpResponse $response): void
    {
        $policies = [];
        foreach ($this->dynamicCollector->collect() as $policy) {
            if ($policy instanceof FetchPolicy) {
                $policies[] = $this->extract($policy);
            }
        }
        if ($policies) {
            $response->setHeader(self::HEADER, $this->serializer->serialize($policies), true);
        }
    }

    /**
     * Remove the policies from the response that is sent to the browser.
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
     * Restore the policies of a cached page.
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
            foreach ($this->serializer->unserialize($header->getFieldValue()) as $policy) {
                $this->dynamicCollector->add(new FetchPolicy(...$policy));
            }
            $result->clearHeader(self::HEADER);
        }

        return $result;
    }

    /**
     * Get the constructor arguments that recreate a policy.
     *
     * @param FetchPolicy $policy
     * @return array
     */
    private function extract(FetchPolicy $policy): array
    {
        return [
            'id' => $policy->getId(),
            'noneAllowed' => $policy->isNoneAllowed(),
            'hostSources' => $policy->getHostSources(),
            'schemeSources' => $policy->getSchemeSources(),
            'selfAllowed' => $policy->isSelfAllowed(),
            'inlineAllowed' => $policy->isInlineAllowed(),
            'evalAllowed' => $policy->isEvalAllowed(),
            'nonceValues' => $policy->getNonceValues(),
            'hashValues' => $policy->getHashes(),
            'dynamicAllowed' => $policy->isDynamicAllowed(),
            'eventHandlersAllowed' => $policy->areEventHandlersAllowed(),
        ];
    }
}
