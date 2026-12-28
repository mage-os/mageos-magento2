<?php

declare(strict_types=1);

namespace MageOS\Installer\Model\Command;

use MageOS\Installer\Model\VO\EnvironmentConfiguration;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Configures Two-Factor Authentication based on environment
 */
class TwoFactorAuthConfigurer
{
    /**
     * Modules that have to be disabled together to turn 2FA off.
     *
     * MageOS_PasskeyAuth declares Magento_TwoFactorAuth in its module sequence, so Magento_TwoFactorAuth can only
     * be disabled together with it. Magento_AdminAdobeImsTwoFactorAuth only exists in Magento distributions.
     * module:disable rejects modules that don't exist, so only the ones that are enabled are passed.
     */
    private const TWO_FACTOR_MODULES = [
        'MageOS_PasskeyAuth',
        'Magento_AdminAdobeImsTwoFactorAuth',
        'Magento_TwoFactorAuth',
    ];

    /**
     * Constructor
     *
     * @param ProcessRunner $processRunner
     */
    public function __construct(
        private readonly ProcessRunner $processRunner
    ) {
    }

    /**
     * Configure 2FA based on environment type
     *
     * @param EnvironmentConfiguration $environment
     * @param string $baseDir
     * @param OutputInterface $output
     * @return bool True if successful
     */
    public function configure(EnvironmentConfiguration $environment, string $baseDir, OutputInterface $output): bool
    {
        $output->writeln('');
        $output->write('<comment>🔐 Configuring Two-Factor Authentication...</comment>');

        // For development environments, offer to disable 2FA
        if ($environment->isDevelopment()) {
            $output->writeln('');
            $output->writeln('<comment>   Development mode detected</comment>');

            $modules = $this->getEnabledTwoFactorModules($baseDir);
            if ($modules === []) {
                $output->writeln('<info>✓ No 2FA module is enabled, nothing to disable</info>');
                return true;
            }

            $moduleList = implode(' ', $modules);
            $disable = \Laravel\Prompts\confirm(
                label: 'Disable Two-Factor Authentication for easier development?',
                default: true,
                hint: 'You can re-enable later with: bin/magento module:enable ' . $moduleList
            );

            if ($disable) {
                $result = $this->processRunner->runMagentoCommand(
                    array_merge(['module:disable'], $modules),
                    $baseDir,
                    timeout: 60
                );

                if ($result->isSuccess()) {
                    $output->writeln('<info>✓ 2FA disabled for development</info>');

                    // Run setup:upgrade to apply module changes
                    $this->processRunner->runMagentoCommand(['setup:upgrade'], $baseDir, timeout: 120);
                    $this->processRunner->runMagentoCommand(['cache:flush'], $baseDir, timeout: 30);

                    return true;
                }

                $output->writeln('<comment>⚠️  Could not disable 2FA automatically</comment>');
                $output->writeln(
                    '<comment>   Disable manually: bin/magento module:disable ' . $moduleList . '</comment>'
                );
                return false;
            }

            $output->writeln('<info>✓ 2FA remains enabled</info>');
            $output->writeln('<comment>   Configure it on first admin login</comment>');
            return true;
        }

        // For production, keep 2FA enabled
        $output->writeln(' <info>✓</info>');
        $output->writeln('<info>✓ 2FA enabled (recommended for production)</info>');
        $output->writeln('<comment>   Configure your authentication app on first admin login</comment>');

        return true;
    }

    /**
     * Get the 2FA modules that are currently enabled
     *
     * @param string $baseDir
     * @return string[]
     */
    private function getEnabledTwoFactorModules(string $baseDir): array
    {
        $result = $this->processRunner->runMagentoCommand(['module:status'], $baseDir, timeout: 60);
        if (!$result->isSuccess()) {
            // Without the module list, fall back to the pair Mage-OS ships
            return ['MageOS_PasskeyAuth', 'Magento_TwoFactorAuth'];
        }

        $enabled = [];
        $inEnabledList = false;
        foreach (preg_split('/\R/', $result->output) ?: [] as $line) {
            $line = trim($line);
            if ($line === 'List of enabled modules:') {
                $inEnabledList = true;
            } elseif ($line === '' || str_ends_with($line, ':')) {
                $inEnabledList = false;
            } elseif ($inEnabledList) {
                $enabled[] = $line;
            }
        }

        return array_values(array_intersect(self::TWO_FACTOR_MODULES, $enabled));
    }
}
