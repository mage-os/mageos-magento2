<?php
/**
 * Copyright 2019 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Csp\Model;

use Magento\Csp\Api\CspRendererInterface;
use Magento\Csp\Api\PolicyCollectorInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\Response\HttpInterface as HttpResponse;

/**
 * @inheritDoc
 */
class CspRenderer implements CspRendererInterface
{
    /**
     * @var PolicyRendererPool
     */
    private $rendererPool;

    /**
     * @var PolicyCollectorInterface
     */
    private $collector;

    /**
     * @var CachedPage
     */
    private CachedPage $cachedPage;

    /**
     * @param PolicyRendererPool $rendererPool
     * @param PolicyCollectorInterface $collector
     * @param CachedPage|null $cachedPage
     */
    public function __construct(
        PolicyRendererPool $rendererPool,
        PolicyCollectorInterface $collector,
        ?CachedPage $cachedPage = null
    ) {
        $this->rendererPool = $rendererPool;
        $this->collector = $collector;
        $this->cachedPage = $cachedPage ?? ObjectManager::getInstance()->get(CachedPage::class);
    }

    /**
     * @inheritDoc
     */
    public function render(HttpResponse $response): void
    {
        $policies = $this->cachedPage->getPolicies() ?? $this->collector->collect();
        foreach ($policies as $policy) {
            $this->rendererPool->getRenderer($policy)->render($policy, $response);
        }
    }
}
