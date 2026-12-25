<?php
/**
 * Parts of the Postgres connection. They live as long as the connection itself, like the MySQL adapter in
 * state-skip-list.php.
 */
declare(strict_types=1);

return [
    '*' => [
        Morozov\PgCompat\DB\Adapter\Pdo\Postgres\Interceptor::class => null,
        Morozov\PgCompat\DB\Connection\CompatBootstrap::class => null,
        Morozov\PgCompat\DB\Connection\DdlCache::class => null,
        Morozov\PgCompat\DB\Connection\PlanCache::class => null,
        Morozov\PgCompat\DB\Connection\StatementGuard::class => null,
        Morozov\PgCompat\Test\Integration\Framework\TransactionalAdapter\Interceptor::class => null,
    ],
];
