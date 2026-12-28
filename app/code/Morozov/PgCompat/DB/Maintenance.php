<?php

declare(strict_types=1);

// phpcs:disable Magento2.SQL.RawQuery -- the SQL itself is the purpose of this class

namespace Morozov\PgCompat\DB;

use Magento\Framework\App\ResourceConnection;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres as PostgresAdapter;

/**
 * Commands that keep a Postgres database fast and small.
 */
class Maintenance
{
    public const ANALYZE = 'analyze';
    public const VACUUM = 'vacuum';
    public const REINDEX = 'reindex';
    public const ALL = 'all';

    /**
     * How long the full rebuild waits for a table that another program uses.
     */
    private const LOCK_TIMEOUT = '60s';

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * Check whether the store uses Postgres
     *
     * @return bool
     */
    public function isPostgres(): bool
    {
        return $this->resource->getConnection() instanceof PostgresAdapter;
    }

    /**
     * Whether the store cannot work during the task, because its tables are locked.
     *
     * @param string $task
     * @return bool
     */
    public function stopsStore(string $task): bool
    {
        return $task === self::ALL;
    }

    /**
     * Run a maintenance task
     *
     * @param string $task
     * @return void
     * @throws \InvalidArgumentException When there is no such task
     * @throws \PDOException
     */
    public function run(string $task): void
    {
        $connection = $this->connection();
        switch ($task) {
            case self::ANALYZE:
                $connection->exec('ANALYZE');
                break;
            case self::VACUUM:
                $connection->exec('VACUUM (ANALYZE, SKIP_LOCKED)');
                break;
            case self::REINDEX:
                $connection->exec('REINDEX (CONCURRENTLY) DATABASE ' . $this->quotedDatabase($connection));
                break;
            case self::ALL:
                // Writes every table and its indexes anew, so it includes the other three.
                $connection->exec("SET lock_timeout = '" . self::LOCK_TIMEOUT . "'");
                try {
                    $connection->exec('VACUUM (FULL, ANALYZE)');
                } finally {
                    $connection->exec('RESET lock_timeout');
                }
                break;
            default:
                throw new \InvalidArgumentException(sprintf(
                    'There is no task "%s". Use %s.',
                    $task,
                    implode(', ', [self::ALL, self::ANALYZE, self::VACUUM, self::REINDEX])
                ));
        }
    }

    /**
     * Size of the database in bytes.
     *
     * @return int
     */
    public function size(): int
    {
        return (int) $this->connection()->query('SELECT pg_database_size(current_database())')->fetchColumn();
    }

    /**
     * Get the quoted name of the current database
     *
     * @param \PDO $connection
     * @return string
     */
    private function quotedDatabase(\PDO $connection): string
    {
        return (string) $connection->query('SELECT quote_ident(current_database())')->fetchColumn();
    }

    /**
     * Get the connection
     *
     * @return \PDO
     */
    private function connection(): \PDO
    {
        return $this->resource->getConnection()->getConnection();
    }
}
