<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB\Connection;

/**
 * Normalizes Magento's MySQL-shaped connection config array into a Postgres DSN and
 * opens the PDO connection - kept separate from the adapter so connection setup can be
 * reasoned about (and, if needed, tested) without the rest of the adapter's behavior.
 */
class ConnectionFactory
{
    /**
     * Removes what the previous request has left, like DISCARD ALL, but keeps the prepared statements and names them.
     */
    private const REUSE = "CLOSE ALL; SET SESSION AUTHORIZATION DEFAULT; RESET ALL; UNLISTEN *;"
        . " SELECT pg_advisory_unlock_all(); DISCARD TEMP; DISCARD SEQUENCES; " . self::SETTINGS . ";"
        . " SELECT name FROM pg_prepared_statements";

    /**
     * A kept plan is used as it is. Otherwise Postgres plans many statements of a page again every time, because the
     * plan made for their values looks a little cheaper to it: 5 ms of planning for 0.5 ms of work.
     */
    private const SETTINGS = "SET TIME ZONE 'UTC'; SET client_encoding TO 'UTF8';"
        . ' SET plan_cache_mode = force_generic_plan';

    /**
     * Number of persistent connections opened by this request.
     *
     * @var int
     */
    private static int $persistentCount = 0;

    /**
     * @param string|null $sapi How PHP runs. Not a default value: setup:di:compile would store its own "cli" here.
     */
    public function __construct(private readonly ?string $sapi = null)
    {
    }

    /**
     * Turn the configuration of core into the one of Postgres
     *
     * Strips MySQL-only config keys and splits a "host:port" value the way Magento's
     * env.php always encodes it, since Postgres config has no separate `port` key.
     *
     * @param array $config
     * @return array
     */
    public function normalize(array $config): array
    {
        unset(
            $config['model'],
            $config['engine'],
            $config['active'],
            $config['type'],
            $config['driver_options'][\PDO::MYSQL_ATTR_MULTI_STATEMENTS]
        );

        if (isset($config['port'])) {
            throw new \Zend_Db_Adapter_Exception('Port must be configured within host parameter (like localhost:5432)');
        }
        if (isset($config['host']) && strpos((string) $config['host'], ':') !== false) {
            [$config['host'], $config['port']] = explode(':', (string) $config['host'], 2);
        }
        return $config;
    }

    /**
     * Build the connection string
     *
     * @param array $normalizedConfig
     * @return string
     */
    public function dsn(array $normalizedConfig): string
    {
        $dsn = sprintf(
            'pgsql:host=%s;dbname=%s',
            $normalizedConfig['host'] ?? '',
            $normalizedConfig['dbname'] ?? ''
        );
        if (!empty($normalizedConfig['port'])) {
            $dsn .= ';port=' . $normalizedConfig['port'];
        }
        return $dsn;
    }

    /**
     * Open a connection
     *
     * @param array $normalizedConfig
     * @param PlanCache|null $planCache Is told about the connection; 'plan_cache' => '0' in env.php switches it off
     * @return \PDO
     */
    public function connect(array $normalizedConfig, ?PlanCache $planCache = null): \PDO
    {
        if (!extension_loaded('pdo_pgsql')) {
            throw new \Zend_Db_Adapter_Exception('pdo_pgsql extension is not installed');
        }
        if (!isset($normalizedConfig['host'])) {
            throw new \Zend_Db_Adapter_Exception('No host configured to connect');
        }

        $persistent = $this->isPersistent($normalizedConfig);
        try {
            $connection = new \PDO(
                $this->dsn($normalizedConfig),
                $normalizedConfig['username'] ?? '',
                $normalizedConfig['password'] ?? '',
                [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_EMULATE_PREPARES => true,
                    \PDO::ATTR_STRINGIFY_FETCHES => true,
                ] + ($persistent ? [\PDO::ATTR_PERSISTENT => 'postgento-' . self::$persistentCount++] : [])
            );
            $statements = null;
            if ($persistent) {
                $statements = $connection->query(self::REUSE)->fetchAll(\PDO::FETCH_COLUMN);
            } else {
                $connection->exec(self::SETTINGS);
            }
            $planCache?->connected($connection, (bool) ($normalizedConfig['plan_cache'] ?? true), $statements);
        } catch (\PDOException $e) {
            throw new \Zend_Db_Adapter_Exception($e->getMessage(), (int) $e->getCode(), $e);
        }

        return $connection;
    }

    /**
     * Whether PHP keeps the connection open for the next request ('persistent' => 1 in env.php).
     *
     * Every adapter of a request needs its own connection, so each gets its own name: PHP would otherwise give
     * the same one to all of them. A command ends together with its connections and may fork, so it never keeps them.
     *
     * @param array $normalizedConfig
     * @return bool
     */
    public function isPersistent(array $normalizedConfig): bool
    {
        return !empty($normalizedConfig['persistent']) && !in_array($this->sapi ?? PHP_SAPI, ['cli', 'phpdbg'], true);
    }
}
