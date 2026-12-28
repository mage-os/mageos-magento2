<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB\Dialect;

/**
 * Tables that the admin shows as lists sorted by any of their columns: the grids of orders, invoices and customers.
 *
 * Their indexes end with the primary key of the table, as every index of InnoDB does, see {@see IndexOrder}.
 * A table is named by the end of its name, so a prefix of the tables does not matter. Another module adds its own
 * tables in etc/di.xml.
 */
class ListTables
{
    /**
     * @param string[] $endings
     */
    public function __construct(private readonly array $endings = [])
    {
    }

    /**
     * Check whether a table is shown as a sorted list
     *
     * @param string $table
     * @return bool
     */
    public function contains(string $table): bool
    {
        foreach ($this->endings as $ending) {
            if ($ending !== '' && str_ends_with($table, $ending)) {
                return true;
            }
        }
        return false;
    }
}
