<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backend\Model\Store;

use Magento\Framework\Exception\LocalizedException;

/**
 * Never proceed with a requested backup if no provider is installed.
 */
class DisabledBackup implements BackupInterface
{
    /**
     * @inheritDoc
     */
    public function execute(): void
    {
        throw new LocalizedException(__('Backup functionality is disabled'));
    }
}
