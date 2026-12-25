<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Integration\Framework;

use Magento\Framework\DB\Ddl\Table;
use Magento\TestFramework\Db\Adapter\TransactionInterface;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;

/**
 * Lets Magento's integration tests undo the changes of each test.
 *
 * MySQL commits when a table is created, so the tables a test leaves behind outlive its rollback, and objects that
 * stay in memory between tests rely on that. Postgres rolls tables back too, therefore they are created again.
 */
class TransactionalAdapter extends Postgres implements TransactionInterface
{
    /** @var Table[] */
    private array $createdTables = [];

    public function createTable(Table $table)
    {
        $result = parent::createTable($table);
        if ($this->getTransactionLevel() > 0) {
            $this->createdTables[$table->getName()] = $table;
        }
        return $result;
    }

    public function dropTable($tableName, $schemaName = null)
    {
        unset($this->createdTables[$tableName]);
        return parent::dropTable($tableName, $schemaName);
    }

    public function beginTransparentTransaction()
    {
        return $this->beginTransaction();
    }

    public function commitTransparentTransaction()
    {
        return $this->commit();
    }

    public function rollbackTransparentTransaction()
    {
        $result = $this->rollBack();
        if ($this->getTransactionLevel() === 0) {
            $tables = $this->createdTables;
            $this->createdTables = [];
            foreach ($tables as $table) {
                if (!$this->isTableExists($table->getName())) {
                    parent::createTable($table);
                }
            }
        }
        return $result;
    }
}
