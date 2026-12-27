<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Tax\Model;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Indexer\CacheContextFactory;
use Magento\Tax\Model\ResourceModel\Calculation\Rate;

/**
 * Refresh cached catalog prices after a tax change becomes visible to other requests.
 */
class ProductPriceCache
{
    /** @var bool */
    private bool $batching = false;

    /** @var bool */
    private bool $pending = false;

    /**
     * @param Rate $rateResource
     * @param CacheInterface $cache
     * @param CacheInterface $blockCache
     * @param CacheContextFactory $contextFactory
     * @param ManagerInterface $events
     */
    public function __construct(
        private readonly Rate $rateResource,
        private readonly CacheInterface $cache,
        private readonly CacheInterface $blockCache,
        private readonly CacheContextFactory $contextFactory,
        private readonly ManagerInterface $events
    ) {
    }

    /**
     * Coalesce invalidations while retaining the importer's per-row commits.
     *
     * @param callable $import
     */
    public function batch(callable $import): void
    {
        if ($this->batching) {
            $import();
            return;
        }

        $this->batching = true;
        try {
            $import();
        } finally {
            // Earlier rows may already be committed when a later row fails.
            $this->batching = false;
            if ($this->pending) {
                $this->pending = false;
                $this->invalidate();
            }
        }
    }

    /**
     * Invalidate once the caller's transaction has committed.
     *
     * @param int|null $rateId Only rates assigned to a rule can affect prices.
     */
    public function invalidate(?int $rateId = null): void
    {
        if ($this->pending || ($rateId !== null && !$this->rateResource->isInRule($rateId))) {
            return;
        }

        if ($this->batching) {
            $this->pending = true;
            return;
        }

        if ($this->rateResource->getConnection()->getTransactionLevel() > 0) {
            $this->rateResource->addCommitCallback($this->clean(...));
            return;
        }
        $this->clean();
    }

    /**
     * Clean price blocks before allowing page caches to refill.
     */
    private function clean(): void
    {
        $context = $this->contextFactory->create();
        $context->registerTags([Product::CACHE_TAG]);
        $tags = $context->getIdentities();
        $this->cache->clean($tags);
        if ($this->blockCache->getFrontend() !== $this->cache->getFrontend()) {
            // Block HTML can be configured to use a cache frontend of its own.
            $this->blockCache->clean($tags);
        }
        $this->events->dispatch('clean_cache_by_tags', ['object' => $context]);
    }
}
