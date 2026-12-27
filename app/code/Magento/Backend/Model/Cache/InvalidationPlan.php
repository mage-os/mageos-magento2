<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backend\Model\Cache;

use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Cache\ConfigInterface;

/**
 * Classify requests using cache metadata only. Never instantiate or clean a cache type to build the report.
 */
class InvalidationPlan
{
    /**
     * @param ConfigInterface $config
     * @param StateInterface $state
     * @param DeploymentConfig $deployment
     * @param ResourceConnection $resource
     */
    public function __construct(
        private readonly ConfigInterface $config,
        private readonly StateInterface $state,
        private readonly DeploymentConfig $deployment,
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * Only registered names may appear in logs. Extensions can pass arbitrary strings to invalidate().
     *
     * @param array $entries
     * @param bool $completed
     * @return array
     */
    public function build(array $entries, bool $completed): array
    {
        $registered = $this->config->getTypes();
        $committed = $completed && $this->resource->getConnection()->getTransactionLevel() === 0;
        $plan = ['types' => [], 'unregistered_requests' => 0];
        foreach ($entries as $type => $entry) {
            if (!isset($registered[$type])) {
                $plan['unregistered_requests'] += $entry['requests'];
                continue;
            }

            $plan['types'][$type] = [
                'requests' => $entry['requests'],
                'decision' => match (true) {
                    $entry['cleaned'] => 'explicit_clean',
                    $entry['pending'] => 'already_pending',
                    !$completed => 'unverified_save',
                    !$committed => 'open_transaction',
                    !$this->state->isEnabled($type) => 'disabled',
                    $this->deployment->get('cache/automatic_invalidation/types/' . $type) !== true => 'manual',
                    default => 'would_refresh',
                },
            ];
        }
        return $plan;
    }
}
