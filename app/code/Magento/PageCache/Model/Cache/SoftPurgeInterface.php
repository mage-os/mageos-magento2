<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\PageCache\Model\Cache;

/**
 * Mark all pages in an external page cache as outdated without deleting them
 */
interface SoftPurgeInterface
{
    /**
     * Mark all pages as outdated.
     *
     * @return bool False unless every cache server has confirmed it
     */
    public function purge(): bool;
}
