<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backend\Test\Unit\Controller\Adminhtml\System\Store;

use Magento\Backend\Controller\Adminhtml\System\Store\Index;
use Magento\Backend\Model\Store\BackupInterface;
use Magento\Backend\Model\Store\DisabledBackup;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;

/**
 * Check the backup decision shared by website, store and store view deletion.
 */
class BackupTest extends TestCase
{
    public function testNoBackupRequested(): void
    {
        $backup = $this->createMock(BackupInterface::class);
        $backup->expects(self::never())->method('execute');
        self::assertTrue($this->runBackup(false, $backup, $this->createStub(ManagerInterface::class)));
    }

    public function testBackupUnavailablePreventsDeletion(): void
    {
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects(self::once())->method('addErrorMessage')->with('Backup functionality is disabled');
        self::assertFalse($this->runBackup(true, new DisabledBackup(), $messages));
    }

    public function testDeletionRequiresSuccessfulBackupWhenRequested(): void
    {
        $backup = $this->createMock(BackupInterface::class);
        $backup->expects(self::once())->method('execute')->willThrowException(
            new LocalizedException(__('Backup functionality is disabled'))
        );
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects(self::once())->method('addErrorMessage')->with('Backup functionality is disabled');
        self::assertFalse($this->runBackup(true, $backup, $messages));
    }

    public function testSuccessfulBackupAllowsDeletion(): void
    {
        $backup = $this->createMock(BackupInterface::class);
        $backup->expects(self::once())->method('execute');
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects(self::once())->method('addSuccessMessage');
        self::assertTrue($this->runBackup(true, $backup, $messages));
    }

    /**
     * Run the protected precondition on a concrete store action.
     *
     * @param bool $requested
     * @param BackupInterface $backup
     * @param ManagerInterface $messages
     * @return bool
     */
    private function runBackup(bool $requested, BackupInterface $backup, ManagerInterface $messages): bool
    {
        $request = $this->createMock(RequestInterface::class);
        $request->expects(self::once())->method('getParam')->with('create_backup')->willReturn($requested);
        $action = (new ObjectManager($this))->getObject(Index::class, [
            'request' => $request,
            'storeBackup' => $backup,
            'messageManager' => $messages,
        ]);
        return (new \ReflectionMethod($action, '_backupDatabase'))->invoke($action);
    }
}
