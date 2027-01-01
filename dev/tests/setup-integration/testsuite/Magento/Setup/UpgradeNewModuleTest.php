<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Setup;

use Magento\Framework\Filesystem\Io\File;
use Magento\TestFramework\Deploy\CliCommand;
use Magento\TestFramework\Deploy\TableData;
use Magento\TestFramework\Deploy\TestModuleManager;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\SetupTestCase;

/**
 * Checks that setup:upgrade installs a module that is not listed in config.php yet
 */
class UpgradeNewModuleTest extends SetupTestCase
{
    private const NEW_MODULE = 'TestSetupDeclarationModule12';

    /**
     * @var TestModuleManager
     */
    private $moduleManager;

    /**
     * @var CliCommand
     */
    private $cliCommand;

    /**
     * @var TableData
     */
    private $tableData;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->moduleManager = $objectManager->get(TestModuleManager::class);
        $this->cliCommand = $objectManager->get(CliCommand::class);
        $this->tableData = $objectManager->get(TableData::class);
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        File::rmdirRecursive(MAGENTO_MODULES_PATH . self::NEW_MODULE);
    }

    /**
     * setup:upgrade installs the new module
     *
     * @moduleName Magento_TestSetupDeclarationModule1
     * @return void
     */
    public function testUpgrade(): void
    {
        $this->addNewModuleToInstalledInstance();

        $this->cliCommand->upgrade();

        $this->assertNewModuleIsInstalled();
    }

    /**
     * setup:upgrade --keep-generated installs the new module as well
     *
     * @moduleName Magento_TestSetupDeclarationModule1
     * @return void
     */
    public function testUpgradeKeepGenerated(): void
    {
        $this->addNewModuleToInstalledInstance();

        $this->cliCommand->upgrade([], ['keep-generated']);

        $this->assertNewModuleIsInstalled();
    }

    /**
     * Install Magento first, so that config.php doesn't list the new module
     *
     * @return void
     */
    private function addNewModuleToInstalledInstance(): void
    {
        // Magento_Store and Magento_Config provide the settings from config.xml
        $this->cliCommand->install(['Magento_TestSetupDeclarationModule1', 'Magento_Store', 'Magento_Config']);
        $this->moduleManager->addModuleFiles('Magento_' . self::NEW_MODULE);
    }

    /**
     * The schema patch and the data patch must have found the module's table and its default setting
     *
     * @return void
     */
    private function assertNewModuleIsInstalled(): void
    {
        self::assertSame(
            [
                ['patch' => 'schema', 'setting' => 'default value'],
                ['patch' => 'data', 'setting' => 'default value']
            ],
            $this->tableData->describeTableData('new_module_table')
        );
    }
}
