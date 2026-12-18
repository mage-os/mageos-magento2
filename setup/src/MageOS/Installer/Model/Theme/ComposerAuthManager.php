<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 */
declare(strict_types=1);

namespace MageOS\Installer\Model\Theme;

/**
 * Manages Composer authentication configuration
 */
class ComposerAuthManager
{
    /**
     * Add Hyva authentication to auth.json
     *
     * Hyva documents `composer config --auth http-basic.hyva-themes.repo.packagist.com token <license key>`:
     * the username is the literal "token" and the password is the license authentication key.
     * The project key only belongs in the repository URL, see addHyvaRepository().
     *
     * @param string $baseDir
     * @param string $apiToken The Hyva license authentication key
     * @return void
     * @throws \RuntimeException
     */
    public function addHyvaAuth(string $baseDir, string $apiToken): void
    {
        $authFile = $baseDir . '/auth.json';

        // Load existing auth.json or create new structure
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        if (file_exists($authFile)) {
            // phpcs:ignore Magento2.Functions.DiscouragedFunction
            $authData = json_decode(file_get_contents($authFile), true);
            if (!is_array($authData)) {
                $authData = [];
            }
        } else {
            $authData = [];
        }

        // Ensure http-basic structure exists
        if (!isset($authData['http-basic'])) {
            $authData['http-basic'] = [];
        }

        // Add Hyva credentials (literal "token" as username, license key as password)
        $authData['http-basic']['hyva-themes.repo.packagist.com'] = [
            'username' => 'token',
            'password' => $apiToken
        ];

        // Write back to auth.json
        $json = json_encode($authData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new \RuntimeException('Failed to encode auth.json');
        }

        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        if (file_put_contents($authFile, $json) === false) {
            throw new \RuntimeException('Failed to write auth.json');
        }

        // Set proper permissions
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        chmod($authFile, 0600);
    }

    /**
     * Add Hyva repository to composer.json
     *
     * @param string $baseDir
     * @param string $projectKey
     * @return void
     * @throws \RuntimeException
     */
    public function addHyvaRepository(string $baseDir, string $projectKey): void
    {
        $composerFile = $baseDir . '/composer.json';

        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        if (!file_exists($composerFile)) {
            throw new \RuntimeException('composer.json not found');
        }

        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        $composerData = json_decode(file_get_contents($composerFile), true);
        if (!is_array($composerData)) {
            throw new \RuntimeException('Invalid composer.json');
        }

        // Ensure repositories structure exists
        if (!isset($composerData['repositories'])) {
            $composerData['repositories'] = [];
        }

        // Add Hyva repository
        $hyvaRepo = [
            'type' => 'composer',
            'url' => sprintf('https://hyva-themes.repo.packagist.com/%s/', $projectKey)
        ];

        // Check if already exists
        $exists = false;
        foreach ($composerData['repositories'] as $repo) {
            if (is_array($repo) &&
                isset($repo['url']) &&
                str_contains($repo['url'], 'hyva-themes.repo.packagist.com')) {
                $exists = true;
                break;
            }
        }

        if (!$exists) {
            $composerData['repositories']['private-packagist'] = $hyvaRepo;
        }

        // Write back to composer.json
        $json = json_encode($composerData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new \RuntimeException('Failed to encode composer.json');
        }

        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        if (file_put_contents($composerFile, $json) === false) {
            throw new \RuntimeException('Failed to write composer.json');
        }
    }
}
