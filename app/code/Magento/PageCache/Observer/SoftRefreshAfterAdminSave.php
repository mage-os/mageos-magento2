<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\PageCache\Observer;

use Magento\Config\Controller\Adminhtml\System\Config\Save;
use Magento\Config\Model\ConfigCacheUpdater;
use Magento\Framework\App\Cache\TypeList;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\PageCache\Model\Cache\SoftRefresh;
use Magento\PageCache\Model\Cache\Type;
use Psr\Log\LoggerInterface;

/**
 * Refresh the pages after a change to the look of the shop instead of asking the administrator to do it.
 *
 * All other changes keep the notice, because the pages may show outdated prices, taxes or stock.
 */
class SoftRefreshAfterAdminSave implements ObserverInterface
{
    /**
     * @param SoftRefresh $softRefresh
     * @param ConfigCacheUpdater $configCacheUpdater
     * @param TypeListInterface $typeList
     * @param ResourceConnection $resource
     * @param LoggerInterface $logger
     * @param array $actions Admin actions that only change the look of the shop
     * @param array $configPaths Exact paths of settings that only change the look of the shop
     */
    public function __construct(
        private readonly SoftRefresh $softRefresh,
        private readonly ConfigCacheUpdater $configCacheUpdater,
        private readonly TypeListInterface $typeList,
        private readonly ResourceConnection $resource,
        private readonly LoggerInterface $logger,
        private readonly array $actions = [],
        private readonly array $configPaths = []
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer): void
    {
        $entries = (array)$observer->getData('entries');
        try {
            if (!$this->isAllowed($observer->getData('controller_action'))
                || $this->resource->getConnection()->getTransactionLevel() !== 0
                || !$this->softRefresh->refresh(array_map('strval', array_keys($entries)))
            ) {
                return;
            }
            // An older notice can be about a price. Only a full refresh settles that.
            if (($entries[Type::TYPE_IDENTIFIER]['pending'] ?? true) === false && $this->typeList instanceof TypeList) {
                $this->typeList->removeInvalidated(Type::TYPE_IDENTIFIER);
            }
        } catch (\Throwable $e) {
            // The change has been saved and the notice is still there.
            $this->logger->warning('The page cache was not refreshed: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * Whether the action can only have changed the look of the shop.
     *
     * @param mixed $action
     * @return bool
     */
    private function isAllowed(mixed $action): bool
    {
        if ($action instanceof Save) {
            $paths = array_filter(
                $action->getChangedPaths() ?? [],
                fn ($path): bool => !$this->configCacheUpdater->isIndependent([$path])
            );
            return $paths && !array_filter($paths, fn ($path): bool => ($this->configPaths[$path] ?? false) !== true);
        }
        foreach ($this->actions as $class => $allowed) {
            if ($allowed === true && $action instanceof $class) {
                return true;
            }
        }
        return false;
    }
}
