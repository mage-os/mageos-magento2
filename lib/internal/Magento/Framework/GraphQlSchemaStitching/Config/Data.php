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
 * Merged GraphQL schema, cached in igbinary format when the extension is loaded
 *
 * Every GraphQL request that reaches PHP decodes the whole schema, which takes several times longer from JSON.
 */
class Data extends \Magento\Framework\Config\Data
{
    /**
     * Keeps the formats apart when PHP processes with different extensions share one cache
     */
    private const IGBINARY_CACHE_ID_SUFFIX = '_igbinary';

    /**
     * @param ReaderInterface $reader
     * @param CacheInterface $cache
     * @param string $cacheId
     * @param SerializerInterface|null $serializer A serializer configured in di.xml takes precedence over igbinary
     * @param array|null $cacheTags
     * @param Igbinary|null $igbinary
     */
    public function __construct(
        ReaderInterface $reader,
        CacheInterface $cache,
        $cacheId,
        ?SerializerInterface $serializer = null,
        ?array $cacheTags = null,
        ?Igbinary $igbinary = null
    ) {
        if ($serializer === null) {
            $igbinary ??= ObjectManager::getInstance()->get(Igbinary::class);
            if ($igbinary->isAvailable()) {
                $serializer = $igbinary;
                $cacheId .= self::IGBINARY_CACHE_ID_SUFFIX;
            }
        }
        parent::__construct($reader, $cache, $cacheId, $serializer, $cacheTags);
    }
}
