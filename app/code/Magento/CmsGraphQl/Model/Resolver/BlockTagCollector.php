<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CmsGraphQl\Model\Resolver;

use Magento\Cms\Model\Block;
use Magento\Cms\Model\Page;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\LayoutInterface;

/**
 * Collect the cache tags of the blocks and widgets that CMS content renders.
 *
 * On the storefront the page cache reads them from the layout. GraphQL returns the rendered content without a layout.
 */
class BlockTagCollector
{
    /**
     * @param LayoutInterface $layout The layout in which the template filter creates its blocks
     */
    public function __construct(private readonly LayoutInterface $layout)
    {
    }

    /**
     * Return the rendered content and the tags of all blocks created on the way.
     *
     * @param callable $render
     * @return array{string, string[]}
     */
    public function collect(callable $render): array
    {
        $existing = $this->layout->getAllBlocks();
        $content = $render();
        $tags = [];
        foreach ($this->layout->getAllBlocks() as $name => $block) {
            if ($block instanceof IdentityInterface && $block !== ($existing[$name] ?? null)) {
                array_push($tags, ...array_values($block->getIdentities()));
            }
        }
        return [$content, array_values(array_unique($tags))];
    }

    /**
     * Whether the resolver cache notices changes of all these tags.
     *
     * It is only cleaned when CMS entities or variables are saved, not for changes of indexed data such as prices.
     *
     * @param string[] $tags
     * @return bool
     */
    public function isResolverCacheable(array $tags): bool
    {
        foreach ($tags as $tag) {
            if (!preg_match('/^(' . Block::CACHE_TAG . '|' . Page::CACHE_TAG . ')(_|$)/', $tag)) {
                return false;
            }
        }
        return true;
    }
}
