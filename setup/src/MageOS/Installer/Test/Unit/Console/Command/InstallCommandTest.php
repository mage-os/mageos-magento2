<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace MageOS\Installer\Test\Unit\Console\Command;

use MageOS\Installer\Console\Command\InstallCommand;
use MageOS\Installer\Console\Command\InstallCommand\Context;
use MageOS\Installer\Model\Writer\ConfigFileManager;
use ReflectionClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests terminal requirements at the interactive installer entry point.
 */
class InstallCommandTest extends TestCase
{
    /**
     * @var bool|null
     */
    public static ?bool $stdinIsTerminal = null;

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        self::$stdinIsTerminal = null;
        parent::tearDown();
    }

    /**
     * Reject unattended execution before reading or writing saved configuration.
     *
     * @param bool $interactive
     * @param bool|null $terminal
     * @return void
     */
    #[DataProvider('unattendedInputProvider')]
    public function testRejectsUnattendedInput(bool $interactive, ?bool $terminal): void
    {
        if ($terminal === null && \stream_isatty(STDIN)) {
            self::markTestSkipped('Requires redirected STDIN.');
        }
        self::$stdinIsTerminal = $terminal;
        $configFileManager = $this->createMock(ConfigFileManager::class);
        foreach (['exists', 'loadContext', 'saveContext', 'delete'] as $method) {
            $configFileManager->expects($this->never())->method($method);
        }
        $context = $this->createContext($configFileManager);
        $tester = new CommandTester(new InstallCommand($context));

        self::assertSame(Command::FAILURE, $tester->execute([], ['interactive' => $interactive]));
        self::assertStringContainsString('requires an interactive terminal', $tester->getDisplay());
        self::assertStringContainsString('bin/magento setup:install', $tester->getDisplay());
        self::assertStringNotContainsString('Welcome to Mage-OS', $tester->getDisplay());
    }

    /**
     * @return array<string, array{bool, bool|null}>
     */
    public static function unattendedInputProvider(): array
    {
        return [
            'native redirected stdin' => [true, null],
            'redirected stdin' => [true, false],
            'no interaction with terminal' => [false, true],
            'no interaction without terminal' => [false, false],
        ];
    }

    /**
     * Interactive execution continues through the existing dependency/configuration checks.
     *
     * @return void
     */
    public function testInteractiveTerminalContinues(): void
    {
        self::$stdinIsTerminal = true;
        $configFileManager = $this->createMock(ConfigFileManager::class);
        if (function_exists('Laravel\\Prompts\\confirm')) {
            $configFileManager->expects($this->once())->method('exists')
                ->willThrowException(new \RuntimeException('Reached configuration check'));
            $configFileManager->expects($this->once())->method('saveContext');
        } else {
            $configFileManager->expects($this->never())->method('exists');
        }
        $context = $this->createContext($configFileManager);
        $tester = new CommandTester(new InstallCommand($context));

        $tester->execute([], ['interactive' => true]);

        self::assertStringNotContainsString('requires an interactive terminal', $tester->getDisplay());
        self::assertStringContainsString(
            function_exists('Laravel\\Prompts\\confirm') ? 'Reached configuration check' : 'laravel/prompts',
            $tester->getDisplay()
        );
    }
    /**
     * Build the dependency group without invoking collectors or other services.
     *
     * @param ConfigFileManager $configFileManager
     * @return Context
     */
    private function createContext(ConfigFileManager $configFileManager): Context
    {
        $arguments = [];
        foreach ((new ReflectionClass(Context::class))->getConstructor()->getParameters() as $parameter) {
            $arguments[] = $parameter->getName() === 'configFileManager'
                ? $configFileManager
                : $this->createStub($parameter->getType()->getName());
        }
        return new Context(...$arguments);
    }
}

namespace MageOS\Installer\Console\Command;

use MageOS\Installer\Test\Unit\Console\Command\InstallCommandTest;

/**
 * Simulate STDIN terminal availability independently of the test runner's terminal.
 *
 * @param resource $stream
 * @return bool
 */
function stream_isatty($stream): bool
{
    return InstallCommandTest::$stdinIsTerminal ?? \stream_isatty($stream);
}
