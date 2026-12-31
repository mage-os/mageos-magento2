<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backend\Observer;

use Magento\Backend\Model\Cache\InvalidationPlanFactory;
use Magento\Config\Controller\Adminhtml\System\Config\Save;
use Magento\Framework\App\Cache\InvalidationCollector;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;

/**
 * The action-specific postdispatch observers have already requested their invalidations.
 */
class ReportCacheInvalidations implements ObserverInterface
{
    /**
     * @param InvalidationCollector $collector
     * @param InvalidationPlanFactory $planFactory
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly InvalidationCollector $collector,
        private readonly InvalidationPlanFactory $planFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer): void
    {
        $entries = $this->collector->finish();
        if (!$entries) {
            return;
        }

        try {
            $action = $observer->getData('controller_action');
            $paths = $action instanceof Save ? $action->getChangedPaths() : null;
            $this->logger->info('Admin cache invalidation dry run', [
                'controller' => is_object($action) ? $action::class : null,
                'changed_path_count' => $paths === null ? null : count($paths),
                'plan' => $this->planFactory->create()->build($entries, $paths !== null),
            ]);
        } catch (\Throwable) {
            // Diagnostics must not turn a committed save into an error or change pending cache flags.
            return;
        }
    }
}
