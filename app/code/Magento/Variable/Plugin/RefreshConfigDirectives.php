<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Variable\Plugin;

use Magento\Config\Model\Config;
use Magento\Config\Model\ResourceModel\Config\Data;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Variable\Model\Config\CacheIdentity;
use Magento\Variable\Model\Source\Variables;
use Magento\Variable\Model\Variable\CacheInvalidator;
use Magento\Variable\Model\Variable\CacheTagCollector;

/**
 * Compare what the template filter sees across the section's configuration reload.
 */
class RefreshConfigDirectives
{
    /**
     * @param CacheTagCollector $collector
     * @param Variables $variables
     * @param StoreManagerInterface $stores
     * @param ReinitableConfigInterface $config
     * @param Data $resource
     * @param CacheInvalidator $invalidator
     */
    public function __construct(
        private readonly CacheTagCollector $collector,
        private readonly Variables $variables,
        private readonly StoreManagerInterface $stores,
        private readonly ReinitableConfigInterface $config,
        private readonly Data $resource,
        private readonly CacheInvalidator $invalidator
    ) {
    }

    /**
     * A delete can commit before a later write or extension fails. Check the effective values in both cases.
     *
     * @param Config $subject
     * @param callable $proceed
     * @return Config
     */
    public function aroundSave(Config $subject, callable $proceed): Config
    {
        if (!$this->collector->isConfigEnabled() || !$subject->getGroups()) {
            return $proceed();
        }
        $section = $subject->getSection() . '/';
        $paths = array_filter(
            $this->variables->getAvailableVars(),
            static fn (string $path): bool => str_starts_with($path, $section)
        );
        if (!$paths) {
            return $proceed();
        }

        $before = [];
        foreach ($this->getStores($subject) as $store) {
            foreach ($paths as $path) {
                $before[(int)$store->getId()][$path] = $this->config->getValue(
                    $path,
                    ScopeInterface::SCOPE_STORE,
                    $store->getId()
                );
            }
        }
        try {
            return $proceed();
        } finally {
            if ($this->resource->getConnection()->getTransactionLevel() > 0) {
                $this->resource->addCommitCallback(fn () => $this->refresh($before));
            } else {
                $this->refresh($before);
            }
        }
    }

    /**
     * Limit lookups to the selected scope on Admin saves. The model also accepts explicit programmatic scopes.
     *
     * @param Config $subject
     * @return \Magento\Store\Api\Data\StoreInterface[]
     */
    private function getStores(Config $subject): array
    {
        if (!$subject->getScope() && $subject->getStore()) {
            return [$this->stores->getStore($subject->getStore())];
        }
        $stores = $this->stores->getStores();
        if (!$subject->getScope() && $subject->getWebsite()) {
            $websiteId = (int)$this->stores->getWebsite($subject->getWebsite())->getId();
            return array_filter($stores, static fn ($store) => (int)$store->getWebsiteId() === $websiteId);
        }
        return $stores;
    }

    /**
     * Batch changed paths across stores while keeping unchanged child overrides warm.
     *
     * @param array $before
     * @return void
     */
    private function refresh(array $before): void
    {
        $tags = [];
        foreach ($before as $storeId => $values) {
            foreach ($values as $path => $previous) {
                if ($previous !== $this->config->getValue($path, ScopeInterface::SCOPE_STORE, $storeId)) {
                    $tags[] = $this->collector->getConfigTag($path, $storeId);
                }
            }
        }
        if ($tags) {
            $this->invalidator->clean(new CacheIdentity($tags));
        }
    }
}
