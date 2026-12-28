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
use Magento\PageCache\Model\App\AfterResponse;
use Magento\PageCache\Model\Config;
use Psr\Log\LoggerInterface;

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
     * @param AfterResponse $afterResponse
     * @param LoggerInterface $logger
     * @param SoftPurgeInterface|null $softPurge
     */
    public function __construct(
        private readonly Config $config,
        private readonly PageGenerations $generations,
        private readonly TypeListInterface $typeList,
        private readonly StateInterface $cacheState,
        private readonly AfterResponse $afterResponse,
        private readonly LoggerInterface $logger,
        private readonly ?SoftPurgeInterface $softPurge = null
    ) {
    }

    /**
     * Clean the cache types the pages are built from and mark the pages as outdated.
     *
     * @param string[] $types The block cache is always included
     * @return bool False if the pages were not marked and still need a refresh
     */
    public function refresh(array $types = []): bool
    {
        $isBuiltIn = $this->config->getType() === Config::BUILT_IN;
        if (!$this->config->isEnabled()
            || !$this->generations->isEnabled()
            || (!$isBuiltIn && $this->softPurge === null)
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
        $this->cleanTypes($types);
        if ($isBuiltIn) {
            return $this->generations->markOutdated($types);
        }
        if (!$this->softPurge->purge()) {
            return false;
        }
        $this->afterResponse->run(fn () => $this->purgeAgain($types));
        return true;
    }

    /**
     * Replace what slow requests have built from the previous content.
     *
     * The built-in cache does this with the next request. Varnish may not send any for a long time.
     *
     * @param string[] $types
     * @return void
     */
    private function purgeAgain(array $types): void
    {
        $this->afterResponse->wait(PageGenerations::SETTLE_SECONDS);
        try {
            $this->cleanTypes($types);
            if ($this->softPurge->purge()) {
                return;
            }
        } catch (\Throwable $e) {
            $this->logger->warning(
                'The pages were not refreshed a second time: ' . $e->getMessage(),
                ['exception' => $e]
            );
        }
        $this->typeList->invalidate(Type::TYPE_IDENTIFIER);
    }

    /**
     * Clean the given cache types.
     *
     * @param string[] $types
     * @return void
     */
    private function cleanTypes(array $types): void
    {
        foreach ($types as $type) {
            $this->typeList->cleanType($type);
        }
    }
}
