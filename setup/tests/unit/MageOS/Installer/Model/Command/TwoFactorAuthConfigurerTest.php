<?php

declare(strict_types=1);

namespace MageOS\Installer\Test\Unit\MageOS\Installer\Model\Command;

use MageOS\Installer\Model\Command\ProcessResult;
use MageOS\Installer\Model\Command\ProcessRunner;
use MageOS\Installer\Model\Command\TwoFactorAuthConfigurer;
use MageOS\Installer\Model\VO\EnvironmentConfiguration;
use Laravel\Prompts\Prompt;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Unit tests for TwoFactorAuthConfigurer
 */
class TwoFactorAuthConfigurerTest extends TestCase
{
    /** @var ProcessRunner */
    private ProcessRunner $processRunnerMock;
    /** @var TwoFactorAuthConfigurer */
    private TwoFactorAuthConfigurer $configurer;
    /** @var BufferedOutput */
    private BufferedOutput $output;

    protected function setUp(): void
    {
        parent::setUp();
        $this->processRunnerMock = $this->createMock(ProcessRunner::class);
        $this->configurer = new TwoFactorAuthConfigurer($this->processRunnerMock);
        $this->output = new BufferedOutput();
    }

    protected function tearDown(): void
    {
        Prompt::interactive(true);
        parent::tearDown();
    }

    public function testConfigureKeeps2faEnabledForProduction(): void
    {
        $prodEnv = new EnvironmentConfiguration(type: 'production', mageMode: 'production');

        // Should not call any commands for production
        $this->processRunnerMock->expects($this->never())
            ->method('runMagentoCommand');

        $result = $this->configurer->configure($prodEnv, '/var/www/magento', $this->output);

        $this->assertTrue($result);
        $outputContent = $this->output->fetch();
        $this->assertStringContainsString('2FA enabled', $outputContent);
    }

    public function testConfigureReturnsTrueForProduction(): void
    {
        $prodEnv = new EnvironmentConfiguration(type: 'production', mageMode: 'production');

        $result = $this->configurer->configure($prodEnv, '/var/www/magento', $this->output);

        $this->assertTrue($result);
    }

    public function testConfigureDisablesPasskeyAuthTogetherWithTwoFactorAuth(): void
    {
        $commands = $this->runDevelopmentConfigure(
            "List of enabled modules:\nMagento_Store\nMageOS_PasskeyAuth\nMagento_TwoFactorAuth\n\n"
            . "List of disabled modules:\nNone\n"
        );

        $this->assertContains(['module:disable', 'MageOS_PasskeyAuth', 'Magento_TwoFactorAuth'], $commands);
        $this->assertContains(['setup:upgrade'], $commands);
    }

    public function testConfigureOnlyDisablesModulesThatAreEnabled(): void
    {
        $commands = $this->runDevelopmentConfigure(
            "List of enabled modules:\nMagento_AdminAdobeImsTwoFactorAuth\nMagento_TwoFactorAuth\n\n"
            . "List of disabled modules:\nMageOS_PasskeyAuth\n"
        );

        $this->assertContains(
            ['module:disable', 'Magento_AdminAdobeImsTwoFactorAuth', 'Magento_TwoFactorAuth'],
            $commands
        );
    }

    public function testConfigureDoesNothingWhenNoTwoFactorModuleIsEnabled(): void
    {
        $commands = $this->runDevelopmentConfigure(
            "List of enabled modules:\nMagento_Store\n\nList of disabled modules:\nMagento_TwoFactorAuth\n"
        );

        $this->assertSame([['module:status']], $commands);
        $this->assertStringContainsString('nothing to disable', $this->output->fetch());
    }

    public function testConfigureFallsBackToTheMageOsPairWhenTheModuleListIsUnavailable(): void
    {
        $commands = [];
        $this->processRunnerMock->method('runMagentoCommand')
            ->willReturnCallback(function (array $command) use (&$commands) {
                $commands[] = $command;
                return new ProcessResult($command !== ['module:status'], '');
            });
        // Without a terminal, the confirmation returns its default: yes
        Prompt::interactive(false);

        $this->configurer->configure(
            new EnvironmentConfiguration(type: 'development', mageMode: 'developer'),
            '/var/www/magento',
            $this->output
        );

        $this->assertContains(['module:disable', 'MageOS_PasskeyAuth', 'Magento_TwoFactorAuth'], $commands);
    }

    /**
     * Run configure() for a development environment and answer yes to the prompt
     *
     * @param string $moduleStatusOutput Output of module:status
     * @return array<array<string>> The Magento commands that were run
     */
    private function runDevelopmentConfigure(string $moduleStatusOutput): array
    {
        $commands = [];
        $this->processRunnerMock->method('runMagentoCommand')
            ->willReturnCallback(function (array $command) use (&$commands, $moduleStatusOutput) {
                $commands[] = $command;
                return new ProcessResult(true, $command === ['module:status'] ? $moduleStatusOutput : '');
            });
        // Without a terminal, the confirmation returns its default: yes
        Prompt::interactive(false);

        $this->configurer->configure(
            new EnvironmentConfiguration(type: 'development', mageMode: 'developer'),
            '/var/www/magento',
            $this->output
        );

        return $commands;
    }
}
