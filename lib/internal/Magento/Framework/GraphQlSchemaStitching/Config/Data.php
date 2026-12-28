<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\GraphQlSchemaStitching\Config;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Config\CacheInterface;
use Magento\Framework\Config\ReaderInterface;
use Magento\Framework\Serialize\Serializer\Igbinary;
use Magento\Framework\Serialize\Serializer\Signed;
use Magento\Framework\Serialize\SerializerInterface;

/**
 * Merged GraphQL schema, served from OPcache where possible and otherwise decoded from the config cache
 *
 * Every GraphQL request that reaches PHP needs the whole schema. The cache entry uses the igbinary format when the
 * extension is loaded, because decoding it from JSON takes several times longer.
 * Unlike JSON, igbinary can instantiate objects, so the cache entry is signed and checked before it is unserialized.
 */
class Data extends \Magento\Framework\Config\Data
{
    /**
     * Keeps the formats apart when PHP processes with different extensions share one cache
     */
    private const IGBINARY_CACHE_ID_SUFFIX = '_igbinary_signed';

    /**
     * Marks the entry that names the current schema. It has the same tags as the schema, so both are cleaned together.
     */
    private const HASH_CACHE_ID_SUFFIX = '_hash';

    /**
     * @var ReaderInterface
     */
    private ReaderInterface $schemaReader;

    /**
     * @var CacheInterface
     */
    private CacheInterface $schemaCache;

    /**
     * @var string
     */
    private string $schemaCacheId;

    /**
     * @var SerializerInterface
     */
    private SerializerInterface $schemaSerializer;

    /**
     * @var CompiledSchema
     */
    private CompiledSchema $compiledSchema;

    /**
     * @var bool
     */
    private bool $signed = false;

    /**
     * @param ReaderInterface $reader
     * @param CacheInterface $cache
     * @param string $cacheId
     * @param SerializerInterface|null $serializer A serializer configured in di.xml takes precedence over igbinary
     * @param array|null $cacheTags
     * @param Igbinary|null $igbinary
     * @param DeploymentConfig|null $deploymentConfig
     * @param CompiledSchema|null $compiledSchema
     */
    public function __construct(
        ReaderInterface $reader,
        CacheInterface $cache,
        $cacheId,
        ?SerializerInterface $serializer = null,
        ?array $cacheTags = null,
        ?Igbinary $igbinary = null,
        ?DeploymentConfig $deploymentConfig = null,
        ?CompiledSchema $compiledSchema = null
    ) {
        if ($serializer === null) {
            $igbinary ??= ObjectManager::getInstance()->get(Igbinary::class);
            if ($igbinary->isAvailable()) {
                $serializer = new Signed(
                    $igbinary,
                    $deploymentConfig ?? ObjectManager::getInstance()->get(DeploymentConfig::class)
                );
                $cacheId .= self::IGBINARY_CACHE_ID_SUFFIX;
                $this->signed = true;
            }
        }
        $this->schemaReader = $reader;
        $this->schemaCache = $cache;
        $this->schemaCacheId = $cacheId;
        $this->schemaSerializer = $serializer ?? ObjectManager::getInstance()->get(SerializerInterface::class);
        $this->compiledSchema = $compiledSchema ?? ObjectManager::getInstance()->get(CompiledSchema::class);
        parent::__construct($reader, $cache, $cacheId, $this->schemaSerializer, $cacheTags);
    }

    /**
     * Rebuild the schema when the signed cache entry was not written by this deployment
     *
     * @return void
     */
    protected function initData()
    {
        try {
            $this->loadSchema();
        } catch (\InvalidArgumentException $e) {
            if (!$this->signed) {
                throw $e;
            }
            $this->schemaCache->remove($this->schemaCacheId);
            $this->loadSchema();
        }
    }

    /**
     * @inheritDoc
     */
    public function reset()
    {
        $this->schemaCache->remove($this->schemaCacheId . self::HASH_CACHE_ID_SUFFIX);
        parent::reset();
    }

    /**
     * Load the schema from OPcache, or from the config cache when this server hasn't compiled it
     *
     * @return void
     */
    private function loadSchema(): void
    {
        if (!$this->compiledSchema->isAvailable()) {
            parent::initData();
            return;
        }

        $hash = $this->schemaCache->load($this->schemaCacheId . self::HASH_CACHE_ID_SUFFIX);
        $schema = is_string($hash) ? $this->compiledSchema->load($hash) : null;
        if ($schema === null) {
            $schema = $this->loadFromCache($hash);
        }
        $this->merge($schema);
    }

    /**
     * Load the schema like the parent class does and compile it for the next requests
     *
     * @param string|bool $knownHash
     * @return array
     */
    private function loadFromCache($knownHash): array
    {
        $serializedSchema = $this->schemaCache->load($this->schemaCacheId);
        if ($serializedSchema === false) {
            $schema = $this->schemaReader->read();
            $serializedSchema = $this->schemaSerializer->serialize($schema);
            $this->schemaCache->save($serializedSchema, $this->schemaCacheId, $this->cacheTags);
        } else {
            $schema = $this->schemaSerializer->unserialize($serializedSchema);
        }

        $hash = hash('sha256', $serializedSchema);
        if ($hash !== $knownHash) {
            $this->schemaCache->save($hash, $this->schemaCacheId . self::HASH_CACHE_ID_SUFFIX, $this->cacheTags);
        }
        $this->compiledSchema->save($hash, $schema);
        return $schema;
    }
}
