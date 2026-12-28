<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\PageCache\Model\Cache;

use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\Cache\Type\Block;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\PageCache\PageGenerations;
use Magento\PageCache\Model\Config;

/**
 * Update all pages after a change without deleting them. Visitors can get the previous page for up to five minutes.
 *
 * Use this for changes to the look of the shop only, never if prices, taxes, stock or permissions can be affected.
 */
class SoftRefresh
{
    /**
     * @param Config $config
     * @param PageGenerations $generations
     * @param TypeListInterface $typeList
     * @param StateInterface $cacheState
     */
    public function __construct(
        private readonly Config $config,
        private readonly PageGenerations $generations,
        private readonly TypeListInterface $typeList,
        private readonly StateInterface $cacheState
    ) {
    }

    /**
     * Clean the cache types the pages are built from and mark the pages as outdated.
     *
     * @param string[] $types The block cache is always included
     * @return bool False if nothing was changed because soft refresh is not available
     */
    public function refresh(array $types = []): bool
    {
        if ($this->config->getType() !== Config::BUILT_IN
            || !$this->config->isEnabled()
            || !$this->generations->isEnabled()
        ) {
            return false;
        }

        $types = array_intersect(
            array_unique([...$types, Block::TYPE_IDENTIFIER]),
            array_keys($this->typeList->getTypeLabels())
        );
        $types = array_values(array_filter(
            $types,
            fn (string $type): bool => $type !== Type::TYPE_IDENTIFIER && $this->cacheState->isEnabled($type)
        ));
        foreach ($types as $type) {
            $this->typeList->cleanType($type);
        }
        return $this->generations->markOutdated($types);
    }
}
