<?php
/**
 * Copyright 2023 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CmsGraphQl\Model\Resolver\Page;

use Magento\Cms\Api\Data\PageInterface;
use Magento\Cms\Model\Page;
use Magento\CmsGraphQl\Model\Resolver\BlockTagCollector;
use Magento\Framework\App\ObjectManager;
use Magento\GraphQlResolverCache\Model\Resolver\Result\Cache\IdentityInterface;

/**
 * Identity for resolved CMS page for resolver cache type
 */
class ResolverCacheIdentity implements IdentityInterface
{
    /**
     * @var string
     */
    private $cacheTag = Page::CACHE_TAG;

    /** @var BlockTagCollector */
    private BlockTagCollector $blockTagCollector;

    /**
     * @param BlockTagCollector|null $blockTagCollector
     */
    public function __construct(?BlockTagCollector $blockTagCollector = null)
    {
        $this->blockTagCollector = $blockTagCollector ?? ObjectManager::getInstance()->get(BlockTagCollector::class);
    }

    /**
     * @inheritdoc
     */
    public function getIdentities($resolvedData, ?array $parentResolvedData = null): array
    {
        $blockTags = $resolvedData['_block_tags'] ?? [];
        if (empty($resolvedData[PageInterface::PAGE_ID])
            || !$this->blockTagCollector->isResolverCacheable($blockTags)
        ) {
            return [];
        }
        return [
            sprintf('%s_%s', $this->cacheTag, $resolvedData[PageInterface::PAGE_ID]),
            ...($resolvedData['_variable_tags'] ?? []),
            ...$blockTags
        ];
    }
}
