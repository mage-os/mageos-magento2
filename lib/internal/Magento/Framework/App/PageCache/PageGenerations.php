<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\App\PageCache;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\PageCache\Model\Cache\Type;

/**
 * Mark all pages of the built-in page cache as outdated without deleting them.
 *
 * Every page is stored with the generation that was current before it was rendered. A new generation makes the older
 * pages outdated. They can still be delivered for a short time while they are rebuilt.
 */
class PageGenerations
{
    /**
     * Setting in app/etc/env.php
     */
    public const CONFIG_PATH = 'cache/soft_refresh';

    /**
     * Nobody receives a page that has been outdated for longer than this number of seconds
     */
    public const MAX_OUTDATED_SECONDS = 300;

    public const FRESH = 'fresh';
    public const OUTDATED = 'outdated';
    public const EXPIRED = 'expired';

    private const CACHE_ID = 'full_page_generations';
    private const LOCK_NAME = 'full_page_generations';

    /**
     * Requests that started before a change can write old content to other cache types after they were cleaned
     */
    public const SETTLE_SECONDS = 5;

    /**
     * The entry has to outlive the pages. Cache backends accept 30 days at most.
     */
    private const LIFETIME = 2592000;
    private const RENEW_SECONDS = 86400;

    /**
     * Pages of a dropped generation count as expired
     */
    private const MAX_GENERATIONS = 100;

    /**
     * @var array{generations: array<int, array{0: string, 1: int}>, types: string[], saved: int}|null
     */
    private ?array $state = null;

    /**
     * @param Type $cache
     * @param DeploymentConfig $deploymentConfig
     * @param SerializerInterface $serializer
     * @param TypeListInterface $typeList
     * @param LockManagerInterface $lockManager
     */
    public function __construct(
        private readonly Type $cache,
        private readonly DeploymentConfig $deploymentConfig,
        private readonly SerializerInterface $serializer,
        private readonly TypeListInterface $typeList,
        private readonly LockManagerInterface $lockManager
    ) {
    }

    /**
     * Whether outdated pages may be delivered. Only PHP-FPM can rebuild a page after the response has been sent.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->deploymentConfig->get(self::CONFIG_PATH) === true && $this->canFinishRequest();
    }

    /**
     * Get the current generation. Call this before rendering a page.
     *
     * @return string Empty if soft refresh is off
     */
    public function getCurrent(): string
    {
        if (!$this->isEnabled()) {
            $this->state = null;
            return '';
        }

        $this->state = $this->load() ?? $this->create();
        $latest = end($this->state['generations']);
        $now = $this->getTime();
        if ($this->state['types'] && $now - $latest[1] >= self::SETTLE_SECONDS) {
            try {
                $this->settle();
            } catch (\Throwable) {
                // Cached pages don't need the database, but the lock does. The next request tries again.
                return $latest[0];
            }
        } elseif ($now - $this->state['saved'] >= self::RENEW_SECONDS) {
            $this->save($this->state);
        }
        return end($this->state['generations'])[0];
    }

    /**
     * Check the generation of a cached page against the state read by getCurrent().
     *
     * @param string $generation
     * @return string
     */
    public function getStatus(string $generation): string
    {
        if ($this->state === null) {
            // Pages from before soft refresh was turned off can be outdated.
            return $generation === '' ? self::FRESH : self::EXPIRED;
        }

        $position = array_search($generation, array_column($this->state['generations'], 0), true);
        if ($position === false) {
            return self::EXPIRED;
        }
        $next = $this->state['generations'][$position + 1] ?? null;
        if ($next === null) {
            return self::FRESH;
        }
        return $this->getTime() - $next[1] < self::MAX_OUTDATED_SECONDS
            ? self::OUTDATED
            : self::EXPIRED;
    }

    /**
     * Whether pages can be rebuilt. Shortly after a change they could still pick up old content.
     *
     * @return bool
     */
    public function isSettled(): bool
    {
        return $this->state !== null && !$this->state['types'];
    }

    /**
     * Mark all existing pages as outdated.
     *
     * @param string[] $types Cache types the pages are built from. They are cleaned once more after a few seconds.
     * @return bool False if the pages were not marked and the caller has to ask for a refresh
     */
    public function markOutdated(array $types = []): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }
        $state = $this->load() ?? ['generations' => [], 'types' => [], 'saved' => 0];
        $state['types'] = array_values(array_unique(array_merge($state['types'], $types)));
        return $this->add($state);
    }

    /**
     * Clean the other cache types again and replace the pages that were built from them in the meantime.
     *
     * @return void
     */
    private function settle(): void
    {
        if (!$this->lockManager->lock(self::LOCK_NAME, 0)) {
            return;
        }
        try {
            $state = $this->load();
            if ($state === null || !$state['types']) {
                $this->state = $state ?? $this->state;
                return;
            }
            foreach ($state['types'] as $type) {
                $this->typeList->cleanType($type);
            }
            $state['types'] = [];
            $this->add($state);
        } finally {
            $this->lockManager->unlock(self::LOCK_NAME);
        }
    }

    /**
     * Add a generation and drop those whose pages have expired.
     *
     * @param array $state
     * @return bool
     */
    private function add(array $state): bool
    {
        $now = $this->getTime();
        $state['generations'][] = [bin2hex(random_bytes(8)), $now];
        while (isset($state['generations'][1])
            && $now - $state['generations'][1][1] >= self::MAX_OUTDATED_SECONDS
        ) {
            array_shift($state['generations']);
        }
        $state['generations'] = array_slice($state['generations'], -self::MAX_GENERATIONS);
        return $this->save($state);
    }

    /**
     * Start with a random generation. A lost entry must never make outdated pages look fresh again.
     *
     * @return array
     */
    private function create(): array
    {
        $this->add(['generations' => [], 'types' => [], 'saved' => 0]);
        // Another request may have been faster.
        return $this->state = $this->load() ?? $this->state;
    }

    /**
     * Read the generations from the shared cache.
     *
     * @return array|null
     */
    private function load(): ?array
    {
        $data = $this->cache->load(self::CACHE_ID);
        return $data ? $this->serializer->unserialize($data) : null;
    }

    /**
     * Write the generations to the shared cache.
     *
     * @param array $state
     * @return bool
     */
    private function save(array $state): bool
    {
        $state['saved'] = $this->getTime();
        $this->state = $state;
        return (bool)$this->cache->save($this->serializer->serialize($state), self::CACHE_ID, [], self::LIFETIME);
    }

    /**
     * Current Unix time.
     *
     * @return int
     */
    protected function getTime(): int
    {
        return time();
    }

    /**
     * Whether the web server interface can end the response before the script.
     *
     * @return bool
     */
    protected function canFinishRequest(): bool
    {
        return function_exists('fastcgi_finish_request');
    }
}
