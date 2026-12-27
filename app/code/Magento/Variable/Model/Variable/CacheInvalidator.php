<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Variable\Model\Variable;

use Magento\Framework\App\Cache\Type\Block;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\Event\ManagerInterface;

/**
 * Propagate the same identities to cached HTML, full pages, proxies and GraphQL after commit.
 */
class CacheInvalidator
{
    /**
     * @param CacheInterface $cache
     * @param CacheInterface $blockCache
     * @param ManagerInterface $events
     * @param TypeListInterface $types
     */
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly CacheInterface $blockCache,
        private readonly ManagerInterface $events,
        private readonly TypeListInterface $types
    ) {
    }

    /**
     * Blocks may use their own frontend. Clean a shared frontend only once.
     *
     * @param IdentityInterface $identity
     * @return void
     */
    public function clean(IdentityInterface $identity): void
    {
        $tags = $identity->getIdentities();
        if (!$tags) {
            return;
        }
        $completed = false;
        try {
            $cleaned = $this->cache->clean($tags);
            if ($this->blockCache->getFrontend() !== $this->cache->getFrontend()) {
                $cleaned = $this->blockCache->clean($tags) && $cleaned;
            }
            $this->events->dispatch('clean_cache_by_tags', ['object' => $identity]);
            $completed = (bool)$cleaned;
        } finally {
            if (!$completed) {
                // A failed purge can leave cached pages containing the old block. Retain the manual recovery path.
                $affected = [Block::TYPE_IDENTIFIER, 'full_page', 'graphql_query_resolver_result'];
                $this->types->invalidate(array_intersect($affected, array_keys($this->types->getTypeLabels())));
            }
        }
    }
}
