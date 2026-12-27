<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Config\Model;

use Magento\Framework\App\Cache\Tag\Resolver;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ValueInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Indexer\CacheContextFactory;

/**
 * Update the caches that depend on system configuration after the values have been reloaded.
 */
class ConfigCacheUpdater
{
    /**
     * @param TypeListInterface $cacheTypeList
     * @param Resolver $tagResolver
     * @param CacheContextFactory $cacheContextFactory
     * @param ManagerInterface $eventManager
     * @param array $independentPaths Exact paths that need no manual refresh, overridable by extensions.
     */
    public function __construct(
        private readonly TypeListInterface $cacheTypeList,
        private readonly Resolver $tagResolver,
        private readonly CacheContextFactory $cacheContextFactory,
        private readonly ManagerInterface $eventManager,
        private readonly array $independentPaths = []
    ) {
    }

    /**
     * Whether no cached content needs a manual refresh after changing these settings.
     *
     * @param array $paths
     * @return bool
     */
    public function isIndependent(array $paths): bool
    {
        foreach ($paths as $path) {
            if (!is_string($path) || ($this->independentPaths[$path] ?? false) !== true) {
                return false;
            }
        }
        return true;
    }

    /**
     * Collect the tags of saved values. A reload replaces the old values, so call this before it.
     *
     * @param ValueInterface[] $values Backend models by path
     * @return string[][] Tags by path
     */
    public function getTags(array $values): array
    {
        return array_filter(array_map($this->tagResolver->getTags(...), $values));
    }

    /**
     * Purge again what visitors may have cached with the old values, and ask for a refresh if one is needed.
     *
     * Other entries of the config cache, such as country lists, can depend on a setting without having a tag for it.
     *
     * @param string[]|null $changedPaths Null if a failed save may have changed any of the settings
     * @param string[][] $tags Result of getTags()
     */
    public function update(?array $changedPaths, array $tags = []): void
    {
        if ($changedPaths === null || !$this->isIndependent($changedPaths)) {
            $this->cacheTypeList->invalidate(ConfigCache::TYPE_IDENTIFIER);
        }

        if ($tags && $changedPaths !== null) {
            $tags = array_intersect_key($tags, array_flip($changedPaths));
        }
        if ($tags) {
            $context = $this->cacheContextFactory->create();
            $context->registerTags(array_unique(array_merge(...array_values($tags))));
            $this->eventManager->dispatch('clean_cache_by_tags', ['object' => $context]);
        }
    }
}
