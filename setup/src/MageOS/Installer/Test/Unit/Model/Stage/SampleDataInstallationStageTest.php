<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace MageOS\Installer\Test\Unit\Model\Stage;

use MageOS\Installer\Model\Command\ProcessResult;
use MageOS\Installer\Model\Command\ProcessRunner;
use MageOS\Installer\Model\InstallationContext;
use MageOS\Installer\Model\Stage\SampleDataInstallationStage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Tests that the sample data is installed by a process that knows the new packages.
 */
class SampleDataInstallationStageTest extends TestCase
{
    /**
     * The modules are installed by a new process, not by the setup:upgrade command of the running one.
     *
     * @return void
     */
    public function testInstallsModulesInNewProcess(): void
    {
        $processRunner = $this->createMock(ProcessRunner::class);
        $processRunner->expects($this->once())
            ->method('runMagentoCommand')
            ->with(['setup:upgrade', '--no-interaction'])
            ->willReturn(new ProcessResult(true, 'Upgrade completed successfully.'));

        $display = $this->execute(Command::SUCCESS, $processRunner);

        self::assertStringContainsString('Sample data installed', $display);
    }

    /**
     * A failed upgrade is reported with its reason.
     *
     * @return void
     */
    public function testReportsFailedUpgrade(): void
    {
        $processRunner = $this->createStub(ProcessRunner::class);
        $processRunner->method('runMagentoCommand')
            ->willReturn(new ProcessResult(false, "Updating modules:\nUpgrade failed: no such table\n", 'exit code 1'));

        $display = $this->execute(Command::SUCCESS, $processRunner);

        self::assertStringContainsString('installation failed: Upgrade failed: no such table', $display);
        self::assertStringNotContainsString('Sample data installed', $display);
    }

    /**
     * Without the packages there is nothing to install.
     *
     * @return void
     */
    public function testReportsFailedDeployment(): void
    {
        $processRunner = $this->createMock(ProcessRunner::class);
        $processRunner->expects($this->never())->method('runMagentoCommand');

        $display = $this->execute(Command::FAILURE, $processRunner);

        self::assertStringContainsString('Sample data installation failed', $display);
        self::assertStringNotContainsString('Sample data installed', $display);
    }

    /**
     * Run the stage with the given result of sampledata:deploy
     *
     * @param int $deployResult
     * @param ProcessRunner $processRunner
     * @return string
     */
    private function execute(int $deployResult, ProcessRunner $processRunner): string
    {
        $deploy = $this->createStub(Command::class);
        $deploy->method('run')->willReturn($deployResult);
        $application = $this->createMock(Application::class);
        $application->expects($this->once())->method('find')->with('sampledata:deploy')->willReturn($deploy);
        $output = new BufferedOutput();

        (new SampleDataInstallationStage($application, $processRunner))->execute(new InstallationContext(), $output);

        return $output->fetch();
    }
}
