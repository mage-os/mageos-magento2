<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\TestSetupDeclarationModule12\Console\Command;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Symfony\Component\Console\Command\Command;

/**
 * Reads a setting in the constructor, so the settings are loaded as soon as the setup application creates its commands
 */
class ReadSettingCommand extends Command
{
    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        parent::__construct('test:read-setting');
        $this->setDescription((string)$scopeConfig->getValue('test_setup_declaration/new_module/setting'));
    }
}
