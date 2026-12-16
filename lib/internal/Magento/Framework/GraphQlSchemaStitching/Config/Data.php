<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\GraphQlSchemaStitching\Config;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Config\CacheInterface;
use Magento\Framework\Config\ReaderInterface;
use Magento\Framework\Serialize\Serializer\Igbinary;
use Magento\Framework\Serialize\SerializerInterface;

/**
 * Merged GraphQL schema, served from OPcache where possible and otherwise decoded from the config cache
 *
 * Every GraphQL request that reaches PHP needs the whole schema. The cache entry uses the igbinary format when the
 * extension is loaded, because decoding it from JSON takes several times longer.
 */
class Data extends \Magento\Framework\Config\Data
{
    /**
     * Keeps the formats apart when PHP processes with different extensions share one cache
     */
    private const IGBINARY_CACHE_ID_SUFFIX = '_igbinary';

    /**
     * Marks the entry that names the current schema. It has the same tags as the schema, so both are cleaned together.
     */
    private const HASH_CACHE_ID_SUFFIX = '_hash';

    /**
     * @var ReaderInterface
     */
    private $reader;

    /**
     * @var CacheInterface
     */
    private $cache;

    /**
     * @var string
     */
    private $cacheId;

    /**
     * @var SerializerInterface
     */
    private $serializer;

    /**
     * @var CompiledSchema
     */
    private $compiledSchema;

    /**
     * @param ReaderInterface $reader
     * @param CacheInterface $cache
     * @param string $cacheId
     * @param SerializerInterface|null $serializer A serializer configured in di.xml takes precedence over igbinary
     * @param array|null $cacheTags
     * @param Igbinary|null $igbinary
     * @param CompiledSchema|null $compiledSchema
     */
    public function __construct(
        ReaderInterface $reader,
        CacheInterface $cache,
        $cacheId,
        ?SerializerInterface $serializer = null,
        ?array $cacheTags = null,
        ?Igbinary $igbinary = null,
        ?CompiledSchema $compiledSchema = null
    ) {
        if ($serializer === null) {
            $igbinary ??= ObjectManager::getInstance()->get(Igbinary::class);
            if ($igbinary->isAvailable()) {
                $serializer = $igbinary;
                $cacheId .= self::IGBINARY_CACHE_ID_SUFFIX;
            }
        }
        $this->reader = $reader;
        $this->cache = $cache;
        $this->cacheId = $cacheId;
        $this->serializer = $serializer ?? ObjectManager::getInstance()->get(SerializerInterface::class);
        $this->compiledSchema = $compiledSchema ?? ObjectManager::getInstance()->get(CompiledSchema::class);
        parent::__construct($reader, $cache, $cacheId, $this->serializer, $cacheTags);
    }

    /**
     * @inheritDoc
     */
    protected function initData()
    {
        if (!$this->compiledSchema->isAvailable()) {
            parent::initData();
            return;
        }

        $hash = $this->cache->load($this->cacheId . self::HASH_CACHE_ID_SUFFIX);
        $schema = is_string($hash) ? $this->compiledSchema->load($hash) : null;
        if ($schema === null) {
            $schema = $this->loadFromCache($hash);
        }
        $this->merge($schema);
    }

    /**
     * @inheritDoc
     */
    public function reset()
    {
        $this->cache->remove($this->cacheId . self::HASH_CACHE_ID_SUFFIX);
        parent::reset();
    }

    /**
     * Load the schema like the parent class does and compile it for the next requests
     *
     * @param string|bool $knownHash
     * @return array
     */
    private function loadFromCache($knownHash): array
    {
        $serializedSchema = $this->cache->load($this->cacheId);
        if ($serializedSchema === false) {
            $schema = $this->reader->read();
            $serializedSchema = $this->serializer->serialize($schema);
            $this->cache->save($serializedSchema, $this->cacheId, $this->cacheTags);
        } else {
            $schema = $this->serializer->unserialize($serializedSchema);
        }

        $hash = hash('sha256', $serializedSchema);
        if ($hash !== $knownHash) {
            $this->cache->save($hash, $this->cacheId . self::HASH_CACHE_ID_SUFFIX, $this->cacheTags);
        }
        $this->compiledSchema->save($hash, $schema);
        return $schema;
    }
}
