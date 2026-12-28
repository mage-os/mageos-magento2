<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backend\Observer;

use Magento\Framework\App\Cache\InvalidationCollector;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\HttpRequestInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

/**
 * Start recording only on explicitly opted-in Admin POST requests.
 */
class CollectCacheInvalidations implements ObserverInterface
{
    /**
     * @param DeploymentConfig $deployment
     * @param InvalidationCollector $collector
     */
    public function __construct(
        private readonly DeploymentConfig $deployment,
        private readonly InvalidationCollector $collector
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer): void
    {
        $request = $observer->getData('request');
        if ($request instanceof HttpRequestInterface && $request->isPost()
            && ($this->deployment->get('cache/automatic_invalidation/mode') === 'dry-run'
                || $this->deployment->get('cache/soft_refresh') === true)
        ) {
            $this->collector->start();
        }
    }
}
