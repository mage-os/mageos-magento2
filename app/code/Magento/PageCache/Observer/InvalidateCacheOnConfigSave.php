<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\PageCache\Observer;

use Magento\Config\Controller\Adminhtml\System\Config\Save;
use Magento\Config\Model\ConfigCacheUpdater;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

/**
 * Keep the page cache warning unless every changed path is known to be safe.
 */
class InvalidateCacheOnConfigSave implements ObserverInterface
{
    /**
     * @param InvalidateCache $invalidateCache
     * @param ConfigCacheUpdater $cacheUpdater
     */
    public function __construct(
        private readonly InvalidateCache $invalidateCache,
        private readonly ConfigCacheUpdater $cacheUpdater
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer): void
    {
        $action = $observer->getData('controller_action');
        $paths = $action instanceof Save ? $action->getChangedPaths() : null;
        // A custom controller or a partially failed save may have changed any setting.
        if ($paths === null || !$this->cacheUpdater->isIndependent($paths)) {
            $this->invalidateCache->execute($observer);
        }
    }
}
