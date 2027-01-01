<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 */
declare(strict_types=1);

namespace MageOS\Installer\Model\Stage;

use MageOS\Installer\Model\Command\ProcessRunner;
use MageOS\Installer\Model\InstallationContext;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\OutputInterface;

class SampleDataInstallationStage extends AbstractStage
{
    /**
     * Constructor
     *
     * @param Application $application
     * @param ProcessRunner $processRunner
     */
    public function __construct(
        private readonly Application $application,
        private readonly ProcessRunner $processRunner
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return 'Sample Data Installation';
    }

    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Install Magento sample data';
    }

    /**
     * @inheritDoc
     */
    public function getProgressWeight(): int
    {
        // Sample data installation is heavy
        return 5;
    }

    /**
     * @inheritDoc
     */
    public function canGoBack(): bool
    {
        return false;
    }

    /**
     * @inheritDoc
     */
    public function shouldSkip(InstallationContext $context): bool
    {
        $sampleData = $context->getSampleData();
        return !$sampleData || !$sampleData->install;
    }

    /**
     * @inheritDoc
     */
    public function execute(InstallationContext $context, OutputInterface $output): StageResult
    {
        $output->writeln('');
        $output->writeln('<comment>🔄 Installing sample data...</comment>');

        try {
            // Deploy sample data
            $sampleDataCommand = $this->application->find('sampledata:deploy');
            $sampleDataInput = new ArrayInput(['command' => 'sampledata:deploy']);
            $sampleDataInput->setInteractive(false);
            if ($sampleDataCommand->run($sampleDataInput, $output) !== Command::SUCCESS) {
                throw new \RuntimeException('Composer could not add the sample data packages.');
            }

            // Install the sample data modules in a new process: this one loaded its modules before Composer added them
            $output->writeln('<comment>🔄 Importing sample data (this may take a few minutes)...</comment>');
            $result = $this->processRunner->runMagentoCommand(['setup:upgrade', '--no-interaction'], BP, 1800);
            if (!$result->isSuccess()) {
                throw new \RuntimeException($result->getLastLine());
            }

            $output->writeln('<info>✓ Sample data installed</info>');
        } catch (\Exception $e) {
            $output->writeln('<comment>⚠️  Sample data installation failed: '
                . OutputFormatter::escape($e->getMessage()) . '</comment>');
            $output->writeln('<comment>   You can install it later with: bin/magento sampledata:deploy'
                . ' && bin/magento setup:upgrade</comment>');
        }

        return StageResult::continue();
    }
}
