<?php
/**
 * Copyright 2026 Mage-OS
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\View\Layout;

/**
 * Reports whether a layout build is in progress.
 *
 * @api
 */
interface BuildStateInterface
{
    /**
     * Whether build() is currently running
     *
     * @return bool
     */
    public function isBuilding(): bool;
}
