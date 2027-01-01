<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace MageOS\Installer\Test\Unit\Model\Command;

use MageOS\Installer\Model\Command\ProcessResult;
use MageOS\Installer\Model\Command\ProcessRunner;
use MageOS\Installer\Model\Command\ThemeConfigurer;
use MageOS\Installer\Model\Theme\ThemeRegistry;
use MageOS\Installer\Model\VO\DatabaseConfiguration;
use MageOS\Installer\Model\VO\ThemeConfiguration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Tests the registration of a theme that isn't in the database yet.
 */
class ThemeConfigurerTest extends TestCase
{
    /**
     * A theme that is missing in the database is registered by a new process.
     *
     * @return void
     */
    public function testRegistersMissingTheme(): void
    {
        $processRunner = $this->createMock(ProcessRunner::class);
        $processRunner->expects($this->once())
            ->method('runMagentoCommand')
            ->with(['setup:upgrade', '--no-interaction'], '/shop')
            ->willReturn(new ProcessResult(true, 'Upgrade completed successfully.'));

        $display = $this->register(new ThemeConfiguration(true, 'hyva'), $processRunner);

        self::assertStringContainsString('✓', $display);
        self::assertStringNotContainsString('failed', $display);
    }

    /**
     * A failed registration is reported with its reason.
     *
     * @return void
     */
    public function testReportsFailedRegistration(): void
    {
        $processRunner = $this->createStub(ProcessRunner::class);
        $processRunner->method('runMagentoCommand')
            ->willReturn(new ProcessResult(false, "Updating modules:\nUpgrade failed: no such table\n", 'exit code 1'));

        $display = $this->register(new ThemeConfiguration(true, 'hyva'), $processRunner);

        self::assertStringContainsString('Run manually: bin/magento setup:upgrade', $display);
        self::assertStringContainsString('Upgrade failed: no such table', $display);
    }

    /**
     * Nothing is registered when no theme is to be installed.
     *
     * @return void
     */
    public function testSkipsWithoutTheme(): void
    {
        $processRunner = $this->createMock(ProcessRunner::class);
        $processRunner->expects($this->never())->method('runMagentoCommand');

        self::assertSame('', $this->register(new ThemeConfiguration(false, ''), $processRunner));
    }

    /**
     * Register the theme with a database that can't be reached, so that the theme isn't found in it
     *
     * @param ThemeConfiguration $theme
     * @param ProcessRunner $processRunner
     * @return string
     */
    private function register(ThemeConfiguration $theme, ProcessRunner $processRunner): string
    {
        $output = new BufferedOutput();
        $database = new DatabaseConfiguration('localhost', 'missing', 'missing', 'missing');

        (new ThemeConfigurer($processRunner, new ThemeRegistry()))->register($theme, $database, '/shop', $output);

        return $output->fetch();
    }
}
