<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backend\Test\Unit\Observer;

use Magento\Backend\Model\Cache\InvalidationPlan;
use Magento\Backend\Model\Cache\InvalidationPlanFactory;
use Magento\Backend\Observer\CollectCacheInvalidations;
use Magento\Backend\Observer\ReportCacheInvalidations;
use Magento\Config\Controller\Adminhtml\System\Config\Save;
use Magento\Framework\App\Cache\InvalidationCollector;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\HttpRequestInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Event\Observer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The dry run is opt-in and reports a completed batch once, without any form data.
 */
class CacheInvalidationsTest extends TestCase
{
    #[DataProvider('inactiveRequests')]
    public function testNoReportForInactiveRequests(bool $post, ?string $mode): void
    {
        $collector = $this->start($post, $mode);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('info');
        $factory = $this->createMock(InvalidationPlanFactory::class);
        $factory->expects(self::never())->method('create');
        (new ReportCacheInvalidations(
            $collector,
            $factory,
            $logger,
            $this->getDeployment($mode),
            $this->createStub(ManagerInterface::class)
        ))->execute(new Observer());
    }

    public static function inactiveRequests(): array
    {
        return [
            'default' => [true, null],
            'off' => [true, 'off'],
            'unsupported mode' => [true, 'apply'],
            'read' => [false, 'dry-run'],
        ];
    }

    #[DataProvider('actions')]
    public function testReportsOnlyCountsAndDecisions(bool $standard, ?array $paths): void
    {
        $collector = $this->start(true, 'dry-run');
        $action = $standard ? $this->createStub(Save::class) : new \stdClass();
        if ($standard) {
            $action->method('getChangedPaths')->willReturn($paths);
        }
        $plan = $this->createMock(InvalidationPlan::class);
        $plan->expects(self::once())->method('build')
            ->with(['full_page' => ['requests' => 2, 'pending' => false, 'cleaned' => false]], $paths !== null)
            ->willReturn(['result']);
        $factory = $this->createStub(InvalidationPlanFactory::class);
        $factory->method('create')->willReturn($plan);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('info')->with('Admin cache invalidation dry run', [
            'controller' => $action::class,
            'changed_path_count' => $paths === null ? null : count($paths),
            'plan' => ['result'],
        ]);
        $observer = new ReportCacheInvalidations(
            $collector,
            $factory,
            $logger,
            $this->getDeployment('dry-run'),
            $this->createStub(ManagerInterface::class)
        );
        $event = new Observer(['controller_action' => $action]);
        $observer->execute($event);
        $observer->execute($event);
    }

    public static function actions(): array
    {
        return [
            'completed save' => [true, ['example/credentials/secret']],
            'failed save' => [true, null],
            'custom controller' => [false, null],
        ];
    }

    public function testDiagnosticsCannotBreakASaveOrLeakToTheNextRequest(): void
    {
        $collector = $this->start(true, 'dry-run');
        $factory = $this->createStub(InvalidationPlanFactory::class);
        $factory->method('create')->willThrowException(new \RuntimeException('Unavailable'));
        $logger = $this->createStub(LoggerInterface::class);
        (new ReportCacheInvalidations(
            $collector,
            $factory,
            $logger,
            $this->getDeployment('dry-run'),
            $this->createStub(ManagerInterface::class)
        ))->execute(new Observer());
        self::assertSame([], $collector->finish());
    }

    public function testSoftRefreshReceivesTheBatchWithoutAReport(): void
    {
        $collector = $this->start(true, null, true);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('info');
        $action = new \stdClass();
        $eventManager = $this->createMock(ManagerInterface::class);
        $eventManager->expects(self::once())->method('dispatch')->with('backend_cache_invalidations_collected', [
            'entries' => ['full_page' => ['requests' => 2, 'pending' => false, 'cleaned' => false]],
            'controller_action' => $action,
        ]);
        $observer = new ReportCacheInvalidations(
            $collector,
            $this->createStub(InvalidationPlanFactory::class),
            $logger,
            $this->getDeployment(null, true),
            $eventManager
        );
        $observer->execute(new Observer(['controller_action' => $action]));
        $observer->execute(new Observer(['controller_action' => $action]));
    }

    private function getDeployment(?string $mode, ?bool $softRefresh = null): DeploymentConfig
    {
        $deployment = $this->createStub(DeploymentConfig::class);
        $deployment->method('get')->willReturnMap([
            ['cache/automatic_invalidation/mode', null, $mode],
            ['cache/soft_refresh', null, $softRefresh],
        ]);
        return $deployment;
    }

    private function start(bool $post, ?string $mode, ?bool $softRefresh = null): InvalidationCollector
    {
        $deployment = $this->getDeployment($mode, $softRefresh);
        $request = $this->createStub(HttpRequestInterface::class);
        $request->method('isPost')->willReturn($post);
        $collector = new InvalidationCollector();
        $observer = new CollectCacheInvalidations($deployment, $collector);
        $observer->execute(new Observer(['request' => $request]));
        $collector->record(['full_page', 'full_page'], []);
        return $collector;
    }
}
