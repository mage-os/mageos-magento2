<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace MageOS\Installer\Test\Unit\Model\Stage;

use MageOS\Installer\Model\Command\CronConfigurer;
use MageOS\Installer\Model\Command\EmailConfigurer;
use MageOS\Installer\Model\Command\IndexerConfigurer;
use MageOS\Installer\Model\Command\ModeConfigurer;
use MageOS\Installer\Model\Command\ProcessRunner;
use MageOS\Installer\Model\Command\ThemeConfigurer;
use MageOS\Installer\Model\Command\TwoFactorAuthConfigurer;
use MageOS\Installer\Model\Config\CronConfig;
use MageOS\Installer\Model\Config\EmailConfig;
use MageOS\Installer\Model\InstallationContext;
use MageOS\Installer\Model\Stage\CompletionStage;
use MageOS\Installer\Model\Stage\PostInstallConfigStage;
use MageOS\Installer\Model\Stage\ThemeInstallationStage;
use MageOS\Installer\Model\Theme\ThemeInstaller;
use MageOS\Installer\Model\VO\DatabaseConfiguration;
use MageOS\Installer\Model\VO\EnvironmentConfiguration;
use MageOS\Installer\Model\VO\ThemeConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Tests that the stages after the theme installation act on its result.
 */
class ThemeInstallationResultTest extends TestCase
{
    /**
     * The completion screen reports the theme as installed only when it was.
     *
     * @param bool $installed
     * @param string $expected
     * @param string $unexpected
     * @return void
     */
    #[DataProvider('completionMessageProvider')]
    public function testCompletionMessage(bool $installed, string $expected, string $unexpected): void
    {
        $context = $this->installTheme($installed);
        $output = new BufferedOutput();

        (new CompletionStage())->execute($context, $output);

        $display = $output->fetch();
        self::assertStringContainsString($expected, $display);
        self::assertStringNotContainsString($unexpected, $display);
    }

    /**
     * @return array<string, array{bool, string, string}>
     */
    public static function completionMessageProvider(): array
    {
        $success = 'Hyva theme has been installed';
        $failure = 'Hyva theme was not installed. The store uses the Luma theme.';

        return [
            'installed' => [true, $success, $failure],
            'failed' => [false, $failure, $success],
        ];
    }

    /**
     * A theme whose installation failed is neither registered nor applied to the store.
     *
     * The registration comes first: production mode and `module:disable` need to know the modules of the theme.
     *
     * @param bool $installed
     * @return void
     */
    #[DataProvider('applyThemeProvider')]
    public function testThemeIsAppliedOnlyWhenInstalled(bool $installed): void
    {
        $context = $this->installTheme($installed);
        $context->setDatabase(DatabaseConfiguration::fromArray([]));
        $themeConfigurer = $this->createStub(ThemeConfigurer::class);
        $calls = [];
        $themeConfigurer->method('register')->willReturnCallback(static function () use (&$calls): void {
            $calls[] = 'register';
        });
        $themeConfigurer->method('apply')->willReturnCallback(static function () use (&$calls): bool {
            $calls[] = 'apply';
            return true;
        });
        $modeConfigurer = $this->createStub(ModeConfigurer::class);
        $modeConfigurer->method('setMode')->willReturnCallback(static function () use (&$calls): bool {
            $calls[] = 'mode';
            return true;
        });
        $context->setEnvironment(new EnvironmentConfiguration('production', 'production'));
        $stage = new PostInstallConfigStage(
            $this->createStub(CronConfig::class),
            $this->createStub(EmailConfig::class),
            $this->createStub(CronConfigurer::class),
            $this->createStub(EmailConfigurer::class),
            $modeConfigurer,
            $themeConfigurer,
            $this->createStub(IndexerConfigurer::class),
            $this->createStub(TwoFactorAuthConfigurer::class),
            $this->createStub(ProcessRunner::class)
        );

        $stage->execute($context, new BufferedOutput());

        self::assertSame($installed ? ['register', 'mode', 'apply'] : ['mode'], $calls);
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function applyThemeProvider(): array
    {
        return ['installed' => [true], 'failed' => [false]];
    }

    /**
     * Run the theme installation stage for Hyva with the given result
     *
     * @param bool $installed
     * @return InstallationContext
     */
    private function installTheme(bool $installed): InstallationContext
    {
        $themeInstaller = $this->createStub(ThemeInstaller::class);
        $themeInstaller->method('install')->willReturn($installed);
        $context = new InstallationContext();
        $context->setTheme(new ThemeConfiguration(true, 'hyva', 'project', 'token'));

        (new ThemeInstallationStage($themeInstaller))->execute($context, new BufferedOutput());

        return $context;
    }
}
