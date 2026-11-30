<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 */
declare(strict_types=1);

namespace MageOS\Installer\Model\Config;

use MageOS\Installer\Model\Detector\SearchEngineDetector;
use MageOS\Installer\Model\Validator\SearchEngineValidator;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\note;
use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\spin;
use function Laravel\Prompts\text;
use function Laravel\Prompts\warning;

/**
 * Collects search engine configuration with Laravel Prompts
 */
class SearchEngineConfig
{
    /**
     * Constructor
     *
     * @param SearchEngineDetector $searchEngineDetector
     * @param SearchEngineValidator $searchEngineValidator
     */
    public function __construct(
        private readonly SearchEngineDetector $searchEngineDetector,
        private readonly SearchEngineValidator $searchEngineValidator
    ) {
    }

    /**
     * Collect search engine configuration
     *
     * @return array{
     *     engine: string,
     *     host: string,
     *     port: int,
     *     prefix: string,
     *     enableAuth: bool,
     *     username: string,
     *     password: string
     * }
     */
    public function collect(): array
    {
        while (true) {
            note('Search Engine');

            // Detect search engine
            $detected = spin(
                message: 'Detecting Elasticsearch/OpenSearch...',
                callback: fn () => $this->searchEngineDetector->detect()
            );

            if ($detected && $detected['engine'] === null) {
                warning(sprintf(
                    'Found a search engine%s on %s:%d, but Mage-OS supports only OpenSearch and Elasticsearch 8.',
                    $detected['version'] ? ' (version ' . $detected['version'] . ')' : '',
                    $detected['host'],
                    $detected['port']
                ));
                $detected = null;
            }

            if ($detected) {
                $engineName = match ($detected['engine']) {
                    'elasticsearch8' => 'Elasticsearch 8 (deprecated)',
                    'opensearch' => 'OpenSearch',
                    default => $detected['engine']
                };

                info(sprintf('✓ Detected %s on %s:%d', $engineName, $detected['host'], $detected['port']));

                $useDetected = confirm(
                    label: sprintf('Use detected %s?', $engineName),
                    default: true,
                    hint: 'Quick setup with detected configuration'
                );

                if ($useDetected) {
                    $prefix = text(
                        label: 'Index prefix (optional)',
                        default: '',
                        placeholder: 'leave empty for no prefix',
                        required: false
                    );

                    $config = [
                        'engine' => $detected['engine'],
                        'host' => $detected['host'],
                        'port' => $detected['port'],
                        'prefix' => $prefix
                    ];
                    $config = array_merge($config, $this->collectAuthenticationConfig());

                    // Test connection
                    if ($this->testConnection($config)) {
                        return $config;
                    }
                    // Failed, retry
                    continue;
                }

                info('Configure manually:');
            } else {
                warning('No search engine detected. Please configure manually.');
            }

            // Manual configuration
            $config = $this->collectManualConfig($detected);

            // Test connection
            if ($this->testConnection($config)) {
                return $config;
            }
            // Failed, retry
        }
    }

    /**
     * Collect search engine config manually
     *
     * @param array|null $detected
     * @return array
     */
    private function collectManualConfig(?array $detected): array
    {
        $defaultEngine = $detected['engine'] ?? 'opensearch';
        $defaultHost = $detected ? sprintf('%s:%d', $detected['host'], $detected['port']) : 'localhost:9200';

        $engine = select(
            label: 'Search engine',
            options: [
                'opensearch' => 'OpenSearch',
                'elasticsearch8' => 'Elasticsearch 8 (deprecated)'
            ],
            default: $defaultEngine,
            hint: 'Select the search engine you are using'
        );

        $hostPort = text(
            label: 'Search engine host',
            default: $defaultHost,
            placeholder: 'localhost:9200',
            hint: 'Format: hostname:port'
        );

        // Parse host and port
        $hostParts = explode(':', $hostPort);
        $host = $hostParts[0];
        $port = isset($hostParts[1]) ? (int)$hostParts[1] : 9200;

        $prefix = text(
            label: 'Index prefix (optional)',
            default: '',
            placeholder: 'leave empty for no prefix',
            required: false
        );

        return [
            'engine' => $engine,
            'host' => $host,
            'port' => $port,
            'prefix' => $prefix,
            ...$this->collectAuthenticationConfig()
        ];
    }

    /**
     * Collect optional HTTP authentication configuration
     *
     * @return array{enableAuth: bool, username: string, password: string}
     */
    private function collectAuthenticationConfig(): array
    {
        $enableAuth = confirm(
            label: 'Enable HTTP authentication?',
            default: false,
            hint: 'Required when the search engine is protected with a username and password'
        );

        if (!$enableAuth) {
            return [
                'enableAuth' => false,
                'username' => '',
                'password' => ''
            ];
        }

        return [
            'enableAuth' => true,
            'username' => text(
                label: 'Search engine username',
                placeholder: 'admin',
                required: true
            ),
            'password' => password(
                label: 'Search engine password',
                hint: 'Password for the search engine user',
                required: true
            )
        ];
    }

    /**
     * Test search engine connection
     *
     * @param array $config
     * @return bool
     */
    private function testConnection(array $config): bool
    {
        $validation = spin(
            message: 'Testing search engine connection...',
            callback: fn () => $this->searchEngineValidator->testConnection(
                $config['engine'],
                $config['host'],
                $config['port'],
                $config['enableAuth'] ? $config['username'] : '',
                $config['enableAuth'] ? $config['password'] : ''
            )
        );

        if ($validation['success']) {
            info('✓ Search engine connection successful!');
            return true;
        }

        error('Search engine connection failed');
        error($validation['error'] ?? 'Unknown error');
        info('Common issues:');
        info('• Wrong engine type selected (OpenSearch vs Elasticsearch)');
        info('• Service not running or not accessible');
        info('• Firewall blocking the connection');

        $retry = confirm(
            label: 'Search engine connection failed. Do you want to reconfigure?',
            default: true
        );

        if (!$retry) {
            throw new \RuntimeException('Search engine connection test failed. Installation aborted.');
        }

        return false;
    }
}
