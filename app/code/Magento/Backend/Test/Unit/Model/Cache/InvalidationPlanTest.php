<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backend\Test\Unit\Model\Cache;

use Magento\Backend\Model\Cache\InvalidationPlan;
use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Cache\ConfigInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use PHPUnit\Framework\TestCase;

/**
 * No flag can be consumed by the pilot, including flags from unregistered extension types.
 */
class InvalidationPlanTest extends TestCase
{
    public function testOnlyRegisteredEnabledAndOptedInTypesAreCandidates(): void
    {
        $plan = $this->createPlan();
        $new = ['requests' => 3, 'pending' => false, 'cleaned' => false];
        $entries = array_fill_keys(['block_html', 'extension', 'disabled', 'manual', 'untrusted-input'], $new);
        $entries['config'] = ['pending' => true] + $new;
        $entries['layout'] = ['cleaned' => true] + $new;
        self::assertSame([
            'types' => [
                'block_html' => ['requests' => 3, 'decision' => 'would_refresh'],
                'extension' => ['requests' => 3, 'decision' => 'manual'],
                'disabled' => ['requests' => 3, 'decision' => 'disabled'],
                'manual' => ['requests' => 3, 'decision' => 'manual'],
                'config' => ['requests' => 3, 'decision' => 'already_pending'],
                'layout' => ['requests' => 3, 'decision' => 'explicit_clean'],
            ],
            'unregistered_requests' => 3,
        ], $plan->build($entries, true));
    }

    public function testUnknownOrIncompleteSavesDoNotQualify(): void
    {
        $entries = ['block_html' => ['requests' => 1, 'pending' => false, 'cleaned' => false]];
        $unknown = $this->createPlan()->build($entries, false);
        self::assertSame('unverified_save', $unknown['types']['block_html']['decision']);
        $pending = $this->createPlan(1)->build($entries, true);
        self::assertSame('open_transaction', $pending['types']['block_html']['decision']);
    }

    private function createPlan(int $level = 0): InvalidationPlan
    {
        $config = $this->createStub(ConfigInterface::class);
        $config->method('getTypes')->willReturn(
            array_fill_keys(['block_html', 'extension', 'manual', 'disabled', 'config', 'layout'], [])
        );
        $state = $this->createStub(StateInterface::class);
        $state->method('isEnabled')->willReturnCallback(static fn ($type) => $type !== 'disabled');
        $deployment = $this->createStub(DeploymentConfig::class);
        $deployment->method('get')->willReturnCallback(static fn ($key) => match ($key) {
            'cache/automatic_invalidation/types/block_html' => true,
            'cache/automatic_invalidation/types/manual' => 'false',
            default => null,
        });
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('getTransactionLevel')->willReturn($level);
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        return new InvalidationPlan($config, $state, $deployment, $resource);
    }
}
