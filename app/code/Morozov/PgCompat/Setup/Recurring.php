<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Setup;

use Magento\Framework\Setup\InstallSchemaInterface;
use Magento\Framework\Setup\ModuleContextInterface;
use Magento\Framework\Setup\SchemaSetupInterface;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres as PostgresAdapter;
use Morozov\PgCompat\DB\Dialect\TableTuning;

/**
 * Runs at the end of every setup:install and setup:upgrade, after the tables and indexes of all modules are there.
 */
class Recurring implements InstallSchemaInterface
{
    /**
     * @param TableTuning $tableTuning
     */
    public function __construct(private readonly TableTuning $tableTuning)
    {
    }

    /**
     * @inheritDoc
     */
    public function install(SchemaSetupInterface $setup, ModuleContextInterface $context)
    {
        $adapter = $setup->getConnection();
        if ($adapter instanceof PostgresAdapter) {
            $this->tableTuning->apply($adapter->getConnection());
        }
    }
}
