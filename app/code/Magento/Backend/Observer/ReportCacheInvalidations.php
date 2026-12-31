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
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Event\ManagerInterface;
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
     * @param DeploymentConfig $deployment
     * @param ManagerInterface $eventManager
     */
    public function __construct(
        private readonly InvalidationCollector $collector,
        private readonly InvalidationPlanFactory $planFactory,
        private readonly LoggerInterface $logger,
        private readonly DeploymentConfig $deployment,
        private readonly ManagerInterface $eventManager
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

        $action = $observer->getData('controller_action');
        if ($this->deployment->get('cache/automatic_invalidation/mode') === 'dry-run') {
            $this->report($entries, $action);
        }
        $this->eventManager->dispatch(
            'backend_cache_invalidations_collected',
            ['entries' => $entries, 'controller_action' => $action]
        );
    }

    /**
     * Log what the save would refresh.
     *
     * @param array $entries
     * @param mixed $action
     * @return void
     */
    private function report(array $entries, mixed $action): void
    {
        try {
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
