<?php

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Setup\ConnectionAdapterRegistrar;
use Morozov\PgCompat\DB\Adapter\Pdo\PostgresFactory;
use Morozov\PgCompat\DB\Postgres;
use Morozov\PgCompat\DB\PostgresQuote;

ComponentRegistrar::register(ComponentRegistrar::MODULE, 'Morozov_PgCompat', __DIR__);

if (class_exists(ConnectionAdapterRegistrar::class)) {
    foreach (['postgresql', 'postgres', 'pgsql'] as $engine) {
        ConnectionAdapterRegistrar::register(
            $engine,
            static fn (ObjectManagerInterface $objectManager, array $config) => new Postgres(
                $config,
                new PostgresFactory($objectManager)
            ),
            static fn () => new PostgresQuote()
        );
    }
}
