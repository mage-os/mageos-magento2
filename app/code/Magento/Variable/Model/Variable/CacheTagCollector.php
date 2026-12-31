<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Variable\Model\Variable;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ObjectManager;
use Magento\Variable\Model\Config\CacheIdentity as ConfigIdentity;
use Magento\Variable\Model\Variable;

/**
 * Collect actual variable lookups while rendering one fragment, including its nested blocks.
 */
class CacheTagCollector
{
    /** @var array<string, true>|null */
    private ?array $tags = null;

    /** @var DeploymentConfig */
    private readonly DeploymentConfig $deploymentConfig;

    /** @var bool|null */
    private ?bool $configEnabled = null;

    /**
     * @param DeploymentConfig|null $deploymentConfig
     */
    public function __construct(?DeploymentConfig $deploymentConfig = null)
    {
        $this->deploymentConfig = $deploymentConfig ?? ObjectManager::getInstance()->get(DeploymentConfig::class);
    }

    /**
     * Use a separate block cache namespace while configuration tracking is enabled.
     *
     * @return bool
     */
    public function isConfigEnabled(): bool
    {
        return $this->configEnabled ??= $this->deploymentConfig->get('cache/cms_config_tags') === true;
    }

    /**
     * Record only allowed directives read during a cacheable render, including empty values.
     *
     * @param string $path
     * @param int $storeId
     * @return void
     */
    public function registerConfig(string $path, int $storeId): void
    {
        if ($this->tags !== null && $this->isConfigEnabled()) {
            $this->tags[$this->getConfigTag($path, $storeId)] = true;
        }
    }

    /**
     * Keep configuration paths and values out of public headers.
     *
     * @param string $path
     * @param int $storeId
     * @return string
     */
    public function getConfigTag(string $path, int $storeId): string
    {
        return ConfigIdentity::PREFIX . $storeId . '_' . substr(hash('sha256', $path), 0, 20);
    }

    /**
     * Return the rendered content and the identities needed to cache it.
     *
     * @param callable $render
     * @return array{string, string[]}
     */
    public function collect(callable $render): array
    {
        $parent = $this->tags;
        $this->tags = [];
        try {
            $content = $render();
            return [$content, array_keys($this->tags)];
        } finally {
            $this->tags = $parent === null ? null : $parent + $this->tags;
        }
    }

    /**
     * Ignore lookups outside a cacheable render, such as those in transactional emails.
     *
     * @param Variable $variable
     * @return void
     */
    public function register(Variable $variable): void
    {
        if ($this->tags !== null) {
            $this->registerTags($this->forLookup($variable));
        }
    }

    /**
     * Include the dependencies of an already cached fragment.
     *
     * @param string[] $tags
     * @return void
     */
    public function registerTags(array $tags): void
    {
        if ($this->tags !== null) {
            foreach ($tags as $tag) {
                $this->tags[$tag] = true;
            }
        }
    }

    /**
     * Depend on the variable for deletion/rename and on the scopes used by the value lookup.
     *
     * @param Variable $variable
     * @return string[]
     */
    private function forLookup(Variable $variable): array
    {
        if (!$variable->getId()) {
            // A single tag handles aliases under the database collation without exposing the directive code.
            return [CacheIdentity::MISSING];
        }
        $tag = CacheIdentity::PREFIX . (int)$variable->getId();
        $storeId = (int)$variable->getStoreId();
        $tags = [$tag, $tag . '_' . $storeId];
        if ($storeId && ($variable->getStoreHtmlValue() === null || $variable->getStorePlainValue() === null)) {
            $tags[] = $tag . '_0';
        }
        return $tags;
    }
}
