<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\PageCache\Test\Unit\Observer;

use Magento\Config\Controller\Adminhtml\System\Config\Save;
use Magento\Config\Model\ConfigCacheUpdater;
use Magento\Framework\App\Cache\TypeList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Event\Observer;
use Magento\PageCache\Model\Cache\SoftRefresh;
use Magento\PageCache\Observer\SoftRefreshAfterAdminSave;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class SoftRefreshAfterAdminSaveTest extends TestCase
{
    /**
     * @param array|null $paths
     * @param bool $expected
     */
    #[DataProvider('getPaths')]
    public function testConfigurationNeedsListedPathsOnly(?array $paths, bool $expected): void
    {
        $this->execute($this->createSave($paths), $expected);
    }

    /**
     * @return array
     */
    public static function getPaths(): array
    {
        return [
            'listed' => [['look/a'], true],
            'listed and one that no page contains' => [['look/a', 'admin/independent'], true],
            'listed and a price setting' => [['look/a', 'tax/display/type'], false],
            'not listed' => [['tax/display/type'], false],
            'switched off by an extension' => [['look/off'], false],
            'no page contains it' => [['admin/independent'], false],
            'nothing changed' => [[], false],
            'failed save' => [null, false],
        ];
    }

    public function testOtherActionsAreRefusedUnlessListed(): void
    {
        $this->execute(new \SplQueue(), true);
        $this->execute(new \stdClass(), false);
        $this->execute(new \SplObjectStorage(), false);
        $this->execute(null, false);
    }

    public function testOpenTransactionKeepsTheNotice(): void
    {
        $this->execute($this->createSave(['look/a']), false, transactionLevel: 1);
    }

    public function testOlderNoticeIsKept(): void
    {
        $this->execute($this->createSave(['look/a']), true, noticeRemoved: false, pending: true);
    }

    public function testNoticeIsKeptIfThePagesWereNotRefreshed(): void
    {
        $this->execute($this->createSave(['look/a']), true, noticeRemoved: false, result: false);
    }

    public function testFailureDoesNotBreakTheSave(): void
    {
        $softRefresh = $this->createStub(SoftRefresh::class);
        $softRefresh->method('refresh')->willThrowException(new \RuntimeException('Cache server is down'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');
        $typeList = $this->createMock(TypeList::class);
        $typeList->expects($this->never())->method('removeInvalidated');
        $this->create($softRefresh, $typeList, 0, $logger)->execute($this->createEvent($this->createSave(['look/a'])));
    }

    /**
     * @param array|null $paths
     * @return Save
     */
    private function createSave(?array $paths): Save
    {
        $action = $this->createStub(Save::class);
        $action->method('getChangedPaths')->willReturn($paths);
        return $action;
    }

    /**
     * @param object|null $action
     * @param bool $pending
     * @return Observer
     */
    private function createEvent(?object $action, bool $pending = false): Observer
    {
        return new Observer([
            'controller_action' => $action,
            'entries' => [
                'config' => ['requests' => 1, 'pending' => true, 'cleaned' => false],
                'full_page' => ['requests' => 1, 'pending' => $pending, 'cleaned' => false],
            ],
        ]);
    }

    /**
     * @param object|null $action
     * @param bool $expected
     * @param bool|null $noticeRemoved
     * @param bool $pending
     * @param bool $result
     * @param int $transactionLevel
     */
    private function execute(
        ?object $action,
        bool $expected,
        ?bool $noticeRemoved = null,
        bool $pending = false,
        bool $result = true,
        int $transactionLevel = 0
    ): void {
        $softRefresh = $this->createMock(SoftRefresh::class);
        $softRefresh->expects($expected ? $this->once() : $this->never())->method('refresh')
            ->with(['config', 'full_page'])->willReturn($result);
        $typeList = $this->createMock(TypeList::class);
        $typeList->expects($noticeRemoved ?? $expected ? $this->once() : $this->never())
            ->method('removeInvalidated')->with('full_page');
        $this->create($softRefresh, $typeList, $transactionLevel, $this->createStub(LoggerInterface::class))
            ->execute($this->createEvent($action, $pending));
    }

    /**
     * @param SoftRefresh $softRefresh
     * @param TypeList $typeList
     * @param int $transactionLevel
     * @param LoggerInterface $logger
     * @return SoftRefreshAfterAdminSave
     */
    private function create(
        SoftRefresh $softRefresh,
        TypeList $typeList,
        int $transactionLevel,
        LoggerInterface $logger
    ): SoftRefreshAfterAdminSave {
        $updater = $this->createStub(ConfigCacheUpdater::class);
        $updater->method('isIndependent')->willReturnCallback(
            static fn (array $paths): bool => $paths === ['admin/independent']
        );
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('getTransactionLevel')->willReturn($transactionLevel);
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        return new SoftRefreshAfterAdminSave(
            $softRefresh,
            $updater,
            $typeList,
            $resource,
            $logger,
            [\SplQueue::class => true, \SplObjectStorage::class => false],
            ['look/a' => true, 'look/off' => false]
        );
    }
}
