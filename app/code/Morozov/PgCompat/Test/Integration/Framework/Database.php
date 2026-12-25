<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Integration\Framework;

use Magento\TestFramework\Db\AbstractDb;
use Morozov\PgCompat\DB\Connection\QueryRewriter;

/**
 * Cleans, saves and restores the database of Magento's integration tests. Needs psql and pg_dump.
 */
class Database extends AbstractDb
{
    public function cleanup()
    {
        $this->run(
            'psql -q -v ON_ERROR_STOP=1 -c %s -c %s',
            [QueryRewriter::CLEAR_DATABASE, 'CREATE SCHEMA public']
        );
    }

    public function isDbDumpExists()
    {
        return file_exists($this->getSetupDbDumpFilename());
    }

    public function storeDbDump()
    {
        $this->run('pg_dump --no-owner --schema=public --extension=citext --extension=pg_trgm -f %s', [$this->getSetupDbDumpFilename()]);
    }

    public function restoreFromDbDump()
    {
        $this->run('psql -q -c %s -c %s -f %s', [
            QueryRewriter::CLEAR_DATABASE,
            'DROP EXTENSION IF EXISTS citext, pg_trgm',
            $this->getSetupDbDumpFilename(),
        ]);
    }

    public function getVendorName()
    {
        return 'postgresql';
    }

    protected function getSetupDbDumpFilename()
    {
        return $this->_varPath . '/setup_dump_postgres_' . $this->_schema . '.sql';
    }

    /**
     * The password goes through the environment, so that it is not shown in the logged command.
     */
    private function run(string $command, array $arguments): void
    {
        [$host, $port] = explode(':', $this->_host . ':5432');
        putenv('PGPASSWORD=' . $this->_password);
        putenv('PGOPTIONS=--client-min-messages=warning');
        try {
            $this->_shell->execute(
                preg_replace('/^(\w+)/', '$1 --host=%s --port=%s --username=%s --dbname=%s', $command),
                [$host, $port, $this->_user, $this->_schema, ...$arguments]
            );
        } finally {
            putenv('PGPASSWORD');
            putenv('PGOPTIONS');
        }
    }
}
