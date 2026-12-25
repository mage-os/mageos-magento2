<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Cron;

use Morozov\PgCompat\DB\Maintenance;

/**
 * Nightly maintenance of the Postgres database. The store stays open.
 *
 * Postgres does this by itself for tables that change a lot. Small ones, such as "store", never reach its limit of 50
 * changes, and without statistics it takes them for much larger and chooses slow plans.
 */
class MaintainDatabase
{
    /**
     * @param Maintenance $maintenance
     */
    public function __construct(private readonly Maintenance $maintenance)
    {
    }

    /**
     * Clean the tables and update their statistics
     *
     * @return void
     */
    public function execute(): void
    {
        if ($this->maintenance->isPostgres()) {
            $this->maintenance->run(Maintenance::VACUUM);
        }
    }
}
