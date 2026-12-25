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
 * Merged GraphQL schema, cached in signed igbinary format when the extension is loaded
 *
 * Every GraphQL request that reaches PHP decodes the whole schema, which takes several times longer from JSON.
 * Unlike JSON, igbinary can instantiate objects, so the cache entry is signed and checked before it is unserialized.
 */
class Data extends \Magento\Framework\Config\Data
{
    /**
     * Keeps the formats apart when PHP processes with different extensions share one cache
     */
    private const IGBINARY_CACHE_ID_SUFFIX = '_igbinary_signed';

    /**
     * @var CacheInterface
     */
    private CacheInterface $schemaCache;

    /**
     * @var string
     */
    private string $schemaCacheId;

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
     */
    public function __construct(
        ReaderInterface $reader,
        CacheInterface $cache,
        $cacheId,
        ?SerializerInterface $serializer = null,
        ?array $cacheTags = null,
        ?Igbinary $igbinary = null,
        ?DeploymentConfig $deploymentConfig = null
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
        $this->schemaCache = $cache;
        $this->schemaCacheId = $cacheId;
        parent::__construct($reader, $cache, $cacheId, $serializer, $cacheTags);
    }

    /**
     * Rebuild the schema when the signed cache entry was not written by this deployment
     *
     * @return void
     */
    protected function initData()
    {
        try {
            parent::initData();
        } catch (\InvalidArgumentException $e) {
            if (!$this->signed) {
                throw $e;
            }
            $this->schemaCache->remove($this->schemaCacheId);
            parent::initData();
        }
    }
}
