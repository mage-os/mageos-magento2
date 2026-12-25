<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB\Dialect;

/**
 * What a table of the store needs on Postgres besides its definition: indexes in the order MySQL sorts rows, and
 * old versions of rows removed at 2%.
 *
 * setup:upgrade gives both to all tables. A table that is made while the store runs gets them at once: indexers drop
 * the table of the customer grid and the tables of catalog rules and make them anew, which left them without both
 * until the next setup:upgrade. The customer grid sorted by date then took 53 ms instead of less than 1 ms.
 */
class TableTuning
{
    /**
     * @param IndexOrder $indexOrder
     * @param AutovacuumThreshold $autovacuumThreshold
     */
    public function __construct(
        private readonly IndexOrder $indexOrder,
        private readonly AutovacuumThreshold $autovacuumThreshold
    ) {
    }

    /**
     * Tune the indexes and the cleaning of one table or of all tables
     *
     * @param \PDO $connection
     * @param string|null $table One table, or null for all tables
     * @return void
     */
    public function apply(\PDO $connection, ?string $table = null): void
    {
        $this->indexOrder->align($connection, $table);
        $this->autovacuumThreshold->lower($connection, $table);
    }
}
