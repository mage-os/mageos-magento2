<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backup\Model;

use Magento\Backend\Model\Store\BackupInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Backup\Db\BackupFactory;
use Magento\Framework\Filesystem;

/**
 * Create a database snapshot before deleting a store.
 */
class StoreBackup implements BackupInterface
{
    /**
     * @param BackupFactory $backupFactory
     * @param Filesystem $filesystem
     */
    public function __construct(
        private readonly BackupFactory $backupFactory,
        private readonly Filesystem $filesystem
    ) {
    }

    /**
     * @inheritDoc
     */
    public function execute(): void
    {
        $backup = $this->backupFactory->createBackupModel();
        $backup->setTime(time())
            ->setType('db')
            ->setPath($this->filesystem->getDirectoryRead(DirectoryList::VAR_DIR)->getAbsolutePath('backups'));
        $this->backupFactory->createBackupDbModel()->createBackup($backup);
    }
}
