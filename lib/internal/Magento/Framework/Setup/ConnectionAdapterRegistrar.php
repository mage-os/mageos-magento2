<?php
/**
 * Copyright 2026 Mage-OS
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Setup;

use Magento\Framework\App\ResourceConnection\ConnectionAdapterInterface;
use Magento\Framework\DB\Platform\Quote;
use Magento\Framework\ObjectManagerInterface;

/**
 * Lets a module provide the database connection that setup uses before any module configuration is loaded.
 *
 * Call register() from the module's registration.php.
 */
class ConnectionAdapterRegistrar
{
    /**
     * @var array<string, array{adapter: callable, quote: callable}>
     */
    private static array $engines = [];

    /**
     * Register the connection for a "db-engine" value
     *
     * @param string $engine
     * @param callable(ObjectManagerInterface, array): ConnectionAdapterInterface $adapter
     * @param callable(): Quote $quote
     * @return void
     */
    public static function register(string $engine, callable $adapter, callable $quote): void
    {
        self::$engines[strtolower($engine)] = ['adapter' => $adapter, 'quote' => $quote];
    }

    /**
     * Get the factories registered for an engine, or null to use the built-in MySQL connection
     *
     * @param string $engine
     * @return array{adapter: callable, quote: callable}|null
     */
    public static function get(string $engine): ?array
    {
        return self::$engines[strtolower($engine)] ?? null;
    }
}
