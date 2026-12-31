<?php
/**
 * Copyright 2023 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CmsGraphQl\Model\Resolver\Block;

use Magento\Cms\Api\Data\BlockInterface;
use Magento\Cms\Model\Block;
use Magento\CmsGraphQl\Model\Resolver\BlockTagCollector;
use Magento\Framework\App\ObjectManager;
use Magento\GraphQlResolverCache\Model\Resolver\Result\Cache\IdentityInterface;

class ResolverCacheIdentity implements IdentityInterface
{
    /**
     * @var string
     */
    private $cacheTag = Block::CACHE_TAG;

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
        $ids = [];
        $items = $resolvedData['items'] ?? [];
        foreach ($items as $item) {
            if (is_array($item) && !empty($item[BlockInterface::BLOCK_ID])) {
                $ids[] = sprintf('%s_%s', $this->cacheTag, $item[BlockInterface::BLOCK_ID]);
                $ids[] = sprintf('%s_%s', $this->cacheTag, $item[BlockInterface::IDENTIFIER]);
                $blockTags = $item['_block_tags'] ?? [];
                if (!$this->blockTagCollector->isResolverCacheable($blockTags)) {
                    return [];
                }
                array_push($ids, ...($item['_variable_tags'] ?? []), ...$blockTags);
            }
        }

        return $ids;
    }
}
