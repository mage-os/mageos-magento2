<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backend\Model\Store;

/**
 * Database backup requested before a website, store or store view is deleted.
 */
interface BackupInterface
{
    /**
     * Create the backup or abort deletion by throwing an exception.
     *
     * @return void
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function execute(): void;
}
