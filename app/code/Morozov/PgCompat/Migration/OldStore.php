<?php

declare(strict_types=1);

// phpcs:disable Magento2.Functions.DiscouragedFunction -- the files belong to another store

namespace Morozov\PgCompat\Migration;

use Magento\Framework\App\DeploymentConfig;

/**
 * The folder of the old Magento: its database settings, encryption key and maintenance mode.
 */
class OldStore
{
    /**
     * @param DeploymentConfig $deploymentConfig
     */
    public function __construct(private readonly DeploymentConfig $deploymentConfig)
    {
    }

    /**
     * Read the database settings of the old store
     *
     * @param string $path
     * @return array{connection: array, prefix: string, problems: string[]}
     */
    public function read(string $path): array
    {
        $file = rtrim($path, '/') . '/app/etc/env.php';
        // phpcs:ignore Magento2.Security.IncludeFile
        $env = is_file($file) ? include $file : null;
        if (!isset($env['db']['connection']['default'])) {
            throw new \InvalidArgumentException("There are no database settings in $file");
        }
        $problems = [];
        if (!is_file(rtrim($path, '/') . '/var/.maintenance.flag')) {
            $problems[] = 'The old store is not in maintenance mode, so an order could be lost.'
                . ' Run "bin/magento maintenance:enable" and "bin/magento cron:remove" in ' . $path;
        }
        $keys = $this->keys((string) ($env['crypt']['key'] ?? ''));
        if (array_diff($keys, $this->keys((string) $this->deploymentConfig->get('crypt/key')))) {
            $problems[] = 'The encryption key of the old store is not in app/etc/env.php of this one.'
                . ' Passwords of payment systems could not be read. Copy crypt/key from ' . $file;
        }
        return [
            'connection' => $env['db']['connection']['default'],
            'prefix' => (string) ($env['db']['table_prefix'] ?? ''),
            'problems' => $problems,
        ];
    }

    /**
     * Split the encryption keys
     *
     * @param string $keys
     * @return string[]
     */
    private function keys(string $keys): array
    {
        return preg_split('/\s+/', trim($keys), -1, PREG_SPLIT_NO_EMPTY);
    }
}
