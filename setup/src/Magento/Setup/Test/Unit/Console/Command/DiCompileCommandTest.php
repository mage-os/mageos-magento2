<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Setup\Test\Unit\Console\Command;

use Magento\Framework\App\Cache;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Config\ConfigOptionsListConstants;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\ObjectManagerInterface;
use Magento\Setup\Console\Command\DiCompileCommand;
use Magento\Setup\Model\ObjectManagerProvider;
use Magento\Setup\Module\Di\App\Task\Manager;
use Magento\Setup\Module\Di\App\Task\OperationFactory;
use Magento\Setup\Module\Di\Code\Reader\ClassesScanner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class DiCompileCommandTest extends TestCase
{
    /** @var DeploymentConfig|MockObject */
    private $deploymentConfigMock;

    /** @var Manager|MockObject */
    private $managerMock;

    /** @var ObjectManagerInterface|MockObject */
    private $objectManagerMock;

    /** @var DiCompileCommand|MockObject */
    private $command;

    /** @var  Cache|MockObject */
    private $cacheMock;

    /** @var  Filesystem|MockObject */
    private $filesystemMock;

    /** @var  File|MockObject */
    private $fileDriverMock;

    /** @var  DirectoryList|MockObject */
    private $directoryListMock;

    /** @var  ComponentRegistrar|MockObject */
    private $componentRegistrarMock;

    /** @var  OutputInterface|MockObject */
    private $outputMock;

    /** @var OutputFormatter */
    private $outputFormatter;

    /** @var Filesystem\Io\File|MockObject */
    private $fileMock;

    protected function setUp(): void
    {
        $this->deploymentConfigMock = $this->createMock(DeploymentConfig::class);
        $objectManagerProviderMock = $this->createMock(ObjectManagerProvider::class);
        $this->objectManagerMock = $this->createMock(ObjectManagerInterface::class);
        $this->cacheMock = $this->getMockBuilder(Cache::class)
            ->disableOriginalConstructor()
            ->getMock();

        $objectManagerProviderMock->expects($this->once())
            ->method('get')
            ->willReturn($this->objectManagerMock);
        $this->managerMock = $this->createMock(Manager::class);
        $this->directoryListMock =
            $this->createMock(DirectoryList::class);
        $this->directoryListMock->expects($this->any())->method('getPath')->willReturnMap([
            [DirectoryList::SETUP, '/path (1)/to/setup/'],
        ]);

        $this->filesystemMock = $this->getMockBuilder(Filesystem::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->fileDriverMock = $this->getMockBuilder(File::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->fileDriverMock->method('getParentDirectory')->willReturnMap(
            [
                ['/path/to/module/one', '/path/to/module'],
                ['/path/to/module', '/path/to'],
                ['/path (1)/to/module/two', '/path (1)/to/module'],
                ['/path (1)/to/module', '/path (1)/to'],
            ]
        );
        $this->componentRegistrarMock = $this->createMock(ComponentRegistrar::class);
        $this->outputFormatter = new OutputFormatter();
        $this->outputMock = $this->createMock(OutputInterface::class);
        $this->outputMock->method('getFormatter')
            ->willReturn($this->outputFormatter);
        $this->fileMock = $this->getMockBuilder(Filesystem\Io\File::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->fileMock->method('getPathInfo')->willReturnMap(
            [
                ['/path/to/module/one', ['basename' => 'one']],
                ['/path/to/module', ['basename' => 'module']],
                ['/path (1)/to/module/two', ['basename' => 'two']],
                ['/path (1)/to/module', ['basename' => 'module']],
            ]
        );

        $this->command = new DiCompileCommand(
            $this->deploymentConfigMock,
            $this->directoryListMock,
            $this->managerMock,
            $objectManagerProviderMock,
            $this->filesystemMock,
            $this->fileDriverMock,
            $this->componentRegistrarMock,
            $this->fileMock
        );
    }

    public function testExecuteModulesNotEnabled()
    {
        $this->deploymentConfigMock->expects($this->once())
            ->method('get')
            ->with(ConfigOptionsListConstants::KEY_MODULES)
            ->willReturn(null);
        $tester = new CommandTester($this->command);
        $tester->execute([]);
        $this->assertEquals(
            'You cannot run this command because modules are not enabled. You can enable modules by running the '
            . "'module:enable --all' command." . PHP_EOL,
            $tester->getDisplay()
        );
    }

    /**
     * @return array
     */
    public static function installedModules(): array
    {
        $fixtures = [
            'Magento_Catalog',
            'Magento_Bundle',
            'Magento_Swatches',
            'Magento_SalesRule',
            'Magento_ImportExport'
        ];
        return [
            'complete' => [array_merge($fixtures, ['Magento_Search']), false, false],
            'no search' => [$fixtures, false, true],
            'catalog with search only' => [['Magento_Catalog', 'Magento_Search'], true, false],
            'no catalog' => [['Magento_Store'], true, true],
        ];
    }

    /**
     * @param string[] $modules
     * @param bool $excludeFixtures
     * @param bool $excludeSearch
     * @return void
     */
    #[DataProvider('installedModules')]
    public function testExecute(array $modules, bool $excludeFixtures, bool $excludeSearch): void
    {
        $this->directoryListMock->expects($this->atLeastOnce())->method('getPath');
        $this->objectManagerMock->expects($this->once())
            ->method('get')
            ->with(Cache::class)
            ->willReturn($this->cacheMock);
        $this->cacheMock->expects($this->once())->method('clean');
        $writeDirectory = $this->createMock(WriteInterface::class);
        $writeDirectory->expects($this->atLeastOnce())->method('delete');
        $this->filesystemMock->expects($this->atLeastOnce())->method('getDirectoryWrite')->willReturn($writeDirectory);

        $this->deploymentConfigMock->expects($this->exactly(2))
            ->method('get')
            ->with(ConfigOptionsListConstants::KEY_MODULES)
            ->willReturn(
                [
                    'Magento_Catalog' => 1,
                    'Module_Test' => 0
                ]
            );
        $paths = array_fill_keys($modules, '/path/to/module/one');
        $paths['Module_Test'] = '/path (1)/to/module/two';
        $this->componentRegistrarMock->expects($this->exactly(2))->method('getPaths')->willReturnMap([
            [ComponentRegistrar::MODULE, $paths],
            [ComponentRegistrar::LIBRARY, ['/path/to/library/one', '/path (1)/to/library/two']],
        ]);

        $progressBar = new ProgressBar($this->outputMock);

        $this->objectManagerMock->expects($this->once())->method('configure')
            ->with($this->callback(function (array $config) use ($excludeFixtures, $excludeSearch): bool {
                $patterns = $config[ClassesScanner::class]['arguments']['excludePatterns']['setup'];
                $excluded = static function (string $file) use ($patterns): bool {
                    foreach ($patterns as $pattern) {
                        if (preg_match($pattern, '/path (1)/to/setup/src/Magento/Setup/' . $file)) {
                            return true;
                        }
                    }
                    return false;
                };
                self::assertTrue($excluded('Test/Unit/Example.php'));
                self::assertFalse($excluded('Model/Installer.php'));
                self::assertSame($excludeFixtures, $excluded('Fixtures/AttributeSet/SwatchesGenerator.php'));
                self::assertSame($excludeFixtures, $excluded('Model/Generator.php'));
                self::assertSame($excludeSearch, $excluded('Model/SearchConfig.php'));
                return true;
            }));
        $this->objectManagerMock
            ->expects($this->once())
            ->method('create')
            ->with(ProgressBar::class)
            ->willReturn($progressBar);

        $operations = [
            OperationFactory::REPOSITORY_GENERATOR,
            OperationFactory::DATA_ATTRIBUTES_GENERATOR,
            OperationFactory::APPLICATION_CODE_GENERATOR,
            OperationFactory::INTERCEPTION,
            OperationFactory::AREA_CONFIG_GENERATOR,
            OperationFactory::INTERCEPTION_CACHE,
            OperationFactory::APPLICATION_ACTION_LIST_GENERATOR,
            OperationFactory::PLUGIN_LIST_GENERATOR,
        ];
        $this->managerMock->expects($this->exactly(9))->method('addOperation')
            ->willReturnCallback(function ($arg1, $arg2) use ($operations) {
                if ($arg1 == OperationFactory::PROXY_GENERATOR && empty($arg2)) {
                    return null;
                } elseif (in_array($arg1, $operations)) {
                    return null;
                }
            });

        $this->managerMock->expects($this->once())->method('process');
        $tester = new CommandTester($this->command);
        $tester->execute([]);
        $this->assertContains(
            'Generated code and dependency injection configuration successfully.',
            explode(PHP_EOL, $tester->getDisplay())
        );
        $this->assertSame(DiCompileCommand::NAME, $this->command->getName());
    }
}
