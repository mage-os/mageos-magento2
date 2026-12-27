<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapters;

use Psr\Cache\CacheItemPoolInterface;

/**
 * Filesystem-specific tag adapter
 */
class FilesystemTagAdapter implements TagAdapterInterface
{
    /**
     * Limits reopen retries after a concurrent unlink() so contention cannot cause an infinite loop.
     */
    private const MUTATE_MAX_ATTEMPTS = 50;

    /**
     * @var CacheItemPoolInterface
     */
    private CacheItemPoolInterface $cachePool;

    /**
     * @var string
     */
    private string $tagDirectory;

    /**
     * @param CacheItemPoolInterface $cachePool
     * @param string $tagDirectory Directory to store tag index files
     */
    public function __construct(CacheItemPoolInterface $cachePool, string $tagDirectory)
    {
        $this->cachePool = $cachePool;
        $this->tagDirectory = rtrim($tagDirectory, '/') . '/tags/';

        // Ensure tag directory exists with proper error handling
        if (!is_dir($this->tagDirectory)) {
            if (!@mkdir($this->tagDirectory, 0770, true) && !is_dir($this->tagDirectory)) {
                throw new \RuntimeException(
                    sprintf('Failed to create tag directory: %s', $this->tagDirectory)
                );
            }
        }
    }

    /**
     * Get tag file path
     *
     * @param string $tag
     * @return string
     */
    private function getTagFile(string $tag): string
    {
        return $this->tagDirectory . $tag;
    }

    /**
     * Read IDs from a tag file
     *
     * @param string $tag
     * @return array
     */
    private function getTagIds(string $tag): array
    {
        $fp = @fopen($this->getTagFile($tag), 'rb');
        if ($fp === false) {
            return [];
        }

        // Writers truncate and rewrite the file in place. Read only once the update is complete.
        try {
            if (!flock($fp, LOCK_SH)) {
                return [];
            }
            $content = stream_get_contents($fp);
        } finally {
            fclose($fp);
        }

        return $content === false ? [] : $this->parseIds($content);
    }

    /**
     * Parse the body of a tag file (one id per line) into an array of ids
     *
     * @param string $content
     * @return array
     */
    private function parseIds(string $content): array
    {
        if ($content === '') {
            return [];
        }

        // IDs are stored one per line
        $ids = trim(substr($content, 0, strrpos($content, "\n") ?: strlen($content)));
        return $ids !== '' ? explode("\n", $ids) : [];
    }

    /**
     * Read, change and write a tag file while holding one exclusive lock
     *
     * Holding the lock across the whole read-modify-write stops concurrent writers from overwriting each
     * other's updates. $transform receives the current ids and returns the new ids, or null to leave the
     * file untouched. An empty result removes the file.
     *
     * @param string $tag
     * @param callable $transform fn(array $ids): ?array
     * @return void
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     * @SuppressWarnings(PHPMD.NPathComplexity)
     */
    private function mutateTagFileLocked(string $tag, callable $transform): void
    {
        $file = $this->getTagFile($tag);

        // Ensure directory exists before writing (defensive check)
        if (!is_dir($this->tagDirectory)) {
            @mkdir($this->tagDirectory, 0770, true);
        }

        // Another process may unlink the file between fopen() and flock(). Writing then would go to an
        // orphaned inode, so check the locked handle still is the file on disk and reopen if it is not.
        for ($attempt = 0; $attempt < self::MUTATE_MAX_ATTEMPTS; $attempt++) {
            $fp = @fopen($file, 'c+');
            if ($fp === false) {
                return;
            }

            if (!flock($fp, LOCK_EX)) {
                fclose($fp);
                return;
            }

            clearstatcache(true, $file);
            $held = @fstat($fp);
            $onDisk = @stat($file);
            if ($held === false || $onDisk === false
                || $held['ino'] !== $onDisk['ino'] || $held['dev'] !== $onDisk['dev']) {
                flock($fp, LOCK_UN);
                fclose($fp);
                continue;
            }

            try {
                $content = stream_get_contents($fp);
                $new = $transform($this->parseIds($content !== false ? $content : ''));

                if ($new === null) {
                    return;
                }

                ftruncate($fp, 0);
                if (empty($new)) {
                    // Unlink while still holding the lock, so a membership another worker writes
                    // after us is not dropped.
                    @unlink($file);
                } else {
                    rewind($fp);
                    fwrite($fp, implode("\n", $new) . "\n");
                    fflush($fp);
                }
            } finally {
                flock($fp, LOCK_UN);
                fclose($fp);
            }
            return;
        }
    }

    /**
     * Add ID to a tag file
     *
     * @param string $tag
     * @param string $id
     * @return void
     */
    private function addIdToTag(string $tag, string $id): void
    {
        $this->mutateTagFileLocked($tag, static function (array $ids) use ($id) {
            if (in_array($id, $ids, true)) {
                return null;
            }
            $ids[] = $id;
            return $ids;
        });
    }

    /**
     * Remove ID from a tag file
     *
     * @param string $tag
     * @param string $id
     * @return void
     */
    private function removeIdFromTag(string $tag, string $id): void
    {
        $this->mutateTagFileLocked($tag, static function (array $ids) use ($id) {
            $key = array_search($id, $ids, true);
            if ($key === false) {
                return null;
            }
            unset($ids[$key]);
            return array_values($ids);
        });
    }

    /**
     * @inheritDoc
     *
     * Uses array_intersect for true AND logic (similar to Colin Mollenhour's File backend)
     */
    public function getIdsMatchingTags(array $tags): array
    {
        if (empty($tags)) {
            return [];
        }

        // Get IDs for first tag
        $tag = array_shift($tags);
        $ids = $this->getTagIds($tag);

        // Intersect with remaining tags (AND logic)
        foreach ($tags as $tag) {
            if (empty($ids)) {
                break; // Early termination optimization
            }
            $ids = array_intersect($ids, $this->getTagIds($tag));
        }

        return array_values(array_unique($ids));
    }

    /**
     * @inheritDoc
     *
     * Uses array_merge for OR logic
     */
    public function getIdsMatchingAnyTags(array $tags): array
    {
        if (empty($tags)) {
            return [];
        }

        $ids = [];
        foreach ($tags as $tag) {
            // phpcs:ignore Magento2.Performance.ForeachArrayMerge
            $ids = array_merge($ids, $this->getTagIds($tag));
        }

        return array_values(array_unique($ids));
    }

    /**
     * @inheritDoc
     *
     * Gets all IDs and removes those matching any of the given tags
     */
    public function getIdsNotMatchingTags(array $tags): array
    {
        if (empty($tags)) {
            // Return all IDs
            return $this->getAllIds();
        }

        // Get all IDs
        $allIds = $this->getAllIds();

        // Get IDs matching any tag
        $matchingIds = $this->getIdsMatchingAnyTags($tags);

        // Return difference
        return array_values(array_diff($allIds, $matchingIds));
    }

    /**
     * Get all cache IDs from all tag files
     *
     * @return array
     */
    private function getAllIds(): array
    {
        $allIds = [];
        $tagFiles = glob($this->tagDirectory . '*');

        if ($tagFiles === false) {
            return [];
        }

        foreach ($tagFiles as $file) {
            if (is_file($file)) {
                $tag = basename($file);
                $ids = $this->getTagIds($tag);
                // phpcs:ignore Magento2.Performance.ForeachArrayMerge
                $allIds = array_merge($allIds, $ids);
            }
        }

        return array_values(array_unique($allIds));
    }

    /**
     * @inheritDoc
     */
    public function deleteByIds(array $ids): bool
    {
        if (empty($ids)) {
            return true;
        }

        $success = $this->cachePool->deleteItems($ids);

        // Ensure changes are committed immediately (matches Zend behavior)
        if (method_exists($this->cachePool, 'commit')) {
            $this->cachePool->commit();
        }

        return $success;
    }

    /**
     * @inheritDoc
     *
     * Maintains tag-to-ID indices in filesystem
     */
    public function onSave(string $id, array $tags): void
    {
        if (empty($tags)) {
            return;
        }

        // Add ID to each tag file
        foreach ($tags as $tag) {
            $this->addIdToTag($tag, $id);
        }
    }

    /**
     * @inheritDoc
     *
     * Removes ID from all tag files
     */
    public function onRemove(string $id): void
    {
        // We need to scan all tag files and remove this ID
        $tagFiles = glob($this->tagDirectory . '*');

        if ($tagFiles === false) {
            return;
        }

        foreach ($tagFiles as $file) {
            if (is_file($file)) {
                $tag = basename($file);
                $this->removeIdFromTag($tag, $id);
            }
        }
    }

    /**
     * @inheritDoc
     */
    public function clearAllIndices(): void
    {
        // Remove all tag files
        $tagFiles = glob($this->tagDirectory . '*');

        if ($tagFiles === false) {
            return;
        }

        foreach ($tagFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }
}
