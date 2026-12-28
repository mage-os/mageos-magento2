<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\App\View\Deployment;

/**
 * Static content deployment options used by the command and asset preprocessors.
 */
class Strategy
{
    public const OPTION = 'strategy';
    public const STANDARD = 'standard';
    public const QUICK = 'quick';
    public const COMPACT = 'compact';
}
