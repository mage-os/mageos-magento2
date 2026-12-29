<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Cache\Frontend\Adapter\Symfony;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Cache\Backend\Database;
use Magento\Framework\Cache\CacheConstants;
use Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapters\TagAdapterInterface;
use Magento\Framework\Serialize\Serializer\Serialize;
use Psr\Cache\CacheItemInterface;
use Symfony\Component\Cache\Adapter\TagAwareAdapterInterface;
use Symfony\Component\Cache\CacheItem;
use Symfony\Component\Cache\PruneableInterface;

/**
 * PSR-6 adapter for Magento's Database backend
 *
 * Wraps Magento\Framework\Cache\Backend\Database to make it PSR-6 compliant.
 * Allows using Magento's existing cache/cache_tag tables with Symfony architecture.
 */
class MagentoDatabaseAdapter implements TagAwareAdapterInterface, TagAdapterInterface, PruneableInterface
{
    private const MAX_TAG_LENGTH = 100;
    private const LONG_TAG_PREFIX = 'LONG|';

    /**
     * @var Database
     */
    private Database $backend;

    /**
     * @var Serialize PHP native serializer (required for binary tag versions)
     */
    private Serialize $serializer;

    /**
     * @var array Deferred items to save
     */
    private array $deferred = [];

    /**
     * @var string Namespace prefix for cache keys
     */
    private string $namespace;

    /**
     * @var int Default lifetime in seconds
     */
    private int $defaultLifetime;

    /**
     * Constructor
     *
     * @param ResourceConnection $resource
     * @param Serialize $serializer PHP native serializer
     * @param string $namespace
     * @param int $defaultLifetime
     */
    public function __construct(
        ResourceConnection $resource,
        Serialize $serializer,
        string $namespace = '',
        int $defaultLifetime = 0
    ) {
        $this->serializer = $serializer;
        $this->namespace = $namespace;
        $this->defaultLifetime = $defaultLifetime;

        // Resolving the connection can read configuration through the cache pool being constructed.
        $this->backend = new Database([
            'adapter_callback' => static fn () => $resource->getConnection(),
            'data_table_callback' => static fn () => $resource->getTableName('cache'),
            'tags_table_callback' => static fn () => $resource->getTableName('cache_tag'),
            'store_data' => true
        ]);
    }

    /**
     * @inheritDoc
     */
    public function getItem(mixed $key): CacheItem
    {
        if (isset($this->deferred[$key])) {
            $this->commit();
        }
        $prefixedKey = $this->getPrefixedKey($key);
        $serializedData = $this->backend->load($prefixedKey);

        // Database backend returns serialized strings - we need to unserialize them
        $value = null;
        $isHit = false;
        $tagVersions = [];
        $expiry = null;

        if ($serializedData !== false) {
            try {
                $unserialized = $this->serializer->unserialize($serializedData);
            } catch (\InvalidArgumentException) {
                // Rows of the previous cache backend contain the plain string. The next save replaces them.
                $serializedData = false;
            }
        }

        if ($serializedData !== false) {
            if ($unserialized !== false && is_array($unserialized)) {
                // New format with tag_versions
                if (array_key_exists('data', $unserialized)) {
                    $value = $unserialized['data'];
                    $tagVersions = $unserialized['tag_versions'] ?? [];
                    if (isset($unserialized['expire'])) {
                        $expiry = (float)$unserialized['expire'];
                    }
                    $isHit = true;
                } else {
                    // Fallback for old format (backward compatibility)
                    $value = $unserialized;
                    if (isset($unserialized['tags'])) {
                        // Old format stores tags, create tag name => tag name mapping
                        $tags = is_array($unserialized['tags']) ? $unserialized['tags'] : [];
                        $tagVersions = array_combine($tags, $tags);
                    }
                    if (isset($unserialized['expire'])) {
                        $expiry = (float)$unserialized['expire'];
                    }
                    $isHit = true;
                }
            } else {
                // Simple value (non-array)
                $value = $unserialized;
                $isHit = true;
            }
        }

        $item = new CacheItem();
        $this->setCacheItemState($item, $key, $value, $isHit, $tagVersions, $expiry);

        return $item;
    }

    /**
     * @inheritDoc
     */
    public function getItems(array $keys = []): iterable
    {
        $items = [];
        foreach ($keys as $key) {
            $items[$key] = $this->getItem($key);
        }
        return $items;
    }

    /**
     * @inheritDoc
     */
    public function hasItem(string $key): bool
    {
        if (isset($this->deferred[$key])) {
            return $this->getItem($key)->isHit();
        }
        $prefixedKey = $this->getPrefixedKey($key);
        return $this->backend->test($prefixedKey) !== false;
    }

    /**
     * @inheritDoc
     */
    public function clear(string $prefix = ''): bool
    {
        $this->deferred = [];
        return $this->backend->clean(CacheConstants::CLEANING_MODE_ALL);
    }

    /**
     * @inheritDoc
     */
    public function prune(): bool
    {
        return $this->backend->clean(CacheConstants::CLEANING_MODE_OLD);
    }

    /**
     * @inheritDoc
     */
    public function deleteItem(string $key): bool
    {
        unset($this->deferred[$key]);
        $prefixedKey = $this->getPrefixedKey($key);
        return $this->backend->remove($prefixedKey) !== false;
    }

    /**
     * @inheritDoc
     */
    public function deleteItems(array $keys): bool
    {
        $success = true;
        foreach ($keys as $key) {
            $success = $this->deleteItem($key) && $success;
        }
        return $success;
    }

    /**
     * @inheritDoc
     */
    public function save(CacheItemInterface $item): bool
    {
        $key = $item->getKey();
        unset($this->deferred[$key]);
        $prefixedKey = $this->getPrefixedKey($key);
        $now = time();
        $expiration = $this->getCacheItemExpiration($item);
        // Symfony stores the versions of tags with an expiry of 0, which means that they never expire.
        if ($expiration && $expiration <= $now) {
            // Passing zero to the database backend would make an expired entry permanent.
            return $this->deleteItem($key);
        }

        // Get value
        $value = $this->getCacheItemValue($item);

        // Keep the original tags in item metadata even when an index key must be shortened.
        $tagVersions = $this->extractTagVersions($item);

        // Create data structure with value, tags, and expiry
        $lifetime = $expiration ? $expiration - $now : ($expiration ?? $this->defaultLifetime);
        $expiryTime = $lifetime ? $now + $lifetime : 0;

        $dataStructure = [
            'data' => $value,
            'tags' => array_keys($tagVersions),
            'tag_versions' => $tagVersions,
            'mtime' => $now,
            'expire' => $expiryTime
        ];

        // Serialize the complete structure using Magento's serializer
        $serializedData = $this->serializer->serialize($dataStructure);

        // Save to database backend
        $tags = $this->indexTags($dataStructure['tags']);
        return $this->backend->save($serializedData, $prefixedKey, $tags, $lifetime);
    }

    /**
     * @inheritDoc
     */
    public function saveDeferred(CacheItemInterface $item): bool
    {
        $this->deferred[$item->getKey()] = $item;
        return true;
    }

    /**
     * @inheritDoc
     */
    public function commit(): bool
    {
        $items = $this->deferred;
        $this->deferred = [];
        $success = true;
        foreach ($items as $item) {
            $success = $this->save($item) && $success;
        }
        return $success;
    }

    /**
     * Get Magento's Database backend
     *
     * @return Database
     */
    public function getBackend(): Database
    {
        return $this->backend;
    }

    /**
     * @inheritDoc
     */
    public function invalidateTags(array $tags): bool
    {
        if (!$tags) {
            return true;
        }
        // Include pending writes in the tag lookup so a later commit cannot restore a purged entry.
        $committed = !$this->deferred || $this->commit();
        return $this->deleteByIds($this->getIdsMatchingAnyTags($tags)) && $committed;
    }

    /**
     * @inheritDoc
     */
    public function getIdsMatchingTags(array $tags): array
    {
        return $tags ? $this->localIds($this->backend->getIdsMatchingTags($this->indexTags($tags))) : [];
    }

    /**
     * @inheritDoc
     */
    public function getIdsMatchingAnyTags(array $tags): array
    {
        return $tags ? $this->localIds($this->backend->getIdsMatchingAnyTags($this->indexTags($tags))) : [];
    }

    /**
     * @inheritDoc
     */
    public function getIdsNotMatchingTags(array $tags): array
    {
        return $this->localIds($this->backend->getIdsNotMatchingTags($this->indexTags($tags)));
    }

    /**
     * The cache_tag primary key stores 100 characters and counts each tag once per entry.
     *
     * @param string[] $tags
     * @return string[]
     */
    private function indexTags(array $tags): array
    {
        $result = [];
        foreach (array_unique($tags) as $tag) {
            $tag = (string)$tag;
            $result[] = strlen($tag) > self::MAX_TAG_LENGTH || str_starts_with($tag, self::LONG_TAG_PREFIX)
                ? self::LONG_TAG_PREFIX . hash('xxh128', $tag)
                : $tag;
        }
        return $result;
    }

    /**
     * The cache tables are shared across frontends. Return only keys in this namespace.
     *
     * @param string[] $ids
     * @return string[]
     */
    private function localIds(array $ids): array
    {
        $keys = [];
        $length = strlen($this->namespace);
        foreach ($ids as $id) {
            if (str_starts_with($id, $this->namespace)) {
                $keys[] = substr($id, $length);
            }
        }
        return $keys;
    }

    /**
     * @inheritDoc
     */
    public function deleteByIds(array $ids): bool
    {
        foreach (array_chunk($ids, 500) as $chunk) {
            if ($this->backend->removeMany(array_map($this->getPrefixedKey(...), $chunk)) === false) {
                return false;
            }
        }
        return true;
    }

    /**
     * @inheritDoc
     */
    // phpcs:disable Magento2.CodeAnalysis.EmptyBlock
    public function onSave(string $id, array $tags): void
    {
        // The backend writes the index together with the data.
    }

    /**
     * @inheritDoc
     */
    public function onRemove(string $id): void
    {
        // The backend removes the index together with the data.
    }

    /**
     * @inheritDoc
     */
    public function clearAllIndices(): void
    {
        // The backend clears both tables.
    }
    // phpcs:enable Magento2.CodeAnalysis.EmptyBlock

    /**
     * Get prefixed cache key
     *
     * @param string $key
     * @return string
     */
    private function getPrefixedKey(string $key): string
    {
        return $this->namespace !== '' ? $this->namespace . $key : $key;
    }

    /**
     * Only index tags assigned for this write. getMetadata() describes the previous value.
     *
     * @param CacheItemInterface $item
     * @return array
     */
    private function extractTagVersions(CacheItemInterface $item): array
    {
        if (!$item instanceof CacheItem) {
            return [];
        }

        $metadata = (new \ReflectionProperty(CacheItem::class, 'newMetadata'))->getValue($item);
        return $metadata[CacheItem::METADATA_TAGS] ?? [];
    }

    /**
     * Set cache item state using reflection
     *
     * @param CacheItem $item
     * @param string $key
     * @param mixed $value
     * @param bool $isHit
     * @param array $tagVersions Tag versions in format ['TAG1' => 'version_bytes']
     * @param float|null $expiry Expiration timestamp
     */
    private function setCacheItemState(
        CacheItem $item,
        string $key,
        $value,
        bool $isHit,
        array $tagVersions = [],
        ?float $expiry = null
    ): void {
        $reflection = new \ReflectionClass($item);

        // Set key
        $keyProperty = $reflection->getProperty('key');
        $keyProperty->setValue($item, $key);

        // Set value
        $valueProperty = $reflection->getProperty('value');
        $valueProperty->setValue($item, $value);

        // Set isHit
        $isHitProperty = $reflection->getProperty('isHit');
        $isHitProperty->setValue($item, $isHit);
        $reflection->getProperty('isTaggable')->setValue($item, true);

        // Set expiry
        if ($expiry !== null && $expiry > 0) {
            $expiryProperty = $reflection->getProperty('expiry');
            $expiryProperty->setValue($item, $expiry);
        }

        // Set metadata with tag versions for TagAwareAdapter compatibility
        // TagAwareAdapter expects metadata[METADATA_TAGS] = ['TAG1' => 'version', 'TAG2' => 'version']
        if (!empty($tagVersions)) {
            $metadataProperty = $reflection->getProperty('metadata');

            // Store tag versions exactly as provided (with actual version bytes)
            $metadata = [
                \Symfony\Component\Cache\CacheItem::METADATA_TAGS => $tagVersions
            ];
            $metadataProperty->setValue($item, $metadata);
        }
    }

    /**
     * Get cache item value using reflection
     *
     * @param CacheItemInterface $item
     * @return mixed
     */
    private function getCacheItemValue(CacheItemInterface $item)
    {
        if ($item instanceof CacheItem) {
            $reflection = new \ReflectionClass($item);
            $valueProperty = $reflection->getProperty('value');
            return $valueProperty->getValue($item);
        }
        return $item->get();
    }

    /**
     * Get cache item expiration using reflection
     *
     * @param CacheItemInterface $item
     * @return int|null
     */
    private function getCacheItemExpiration(CacheItemInterface $item): ?int
    {
        if ($item instanceof CacheItem) {
            $reflection = new \ReflectionClass($item);
            $expiryProperty = $reflection->getProperty('expiry');
            $expiry = $expiryProperty->getValue($item);
            return $expiry !== null ? (int)$expiry : null;
        }
        return null;
    }
}
