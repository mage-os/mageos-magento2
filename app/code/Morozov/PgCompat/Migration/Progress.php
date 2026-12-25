<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Migration;

/**
 * Hears how far the migration is.
 */
// phpcs:ignore Magento2.NamingConvention.InterfaceName
interface Progress
{
    /**
     * A new step has begun; the one before it has succeeded.
     *
     * @param string $title
     * @param int $units How much there is to do, 0 when it is not known
     * @param string $unit What is counted, for example "rows"
     * @return void
     */
    public function step(string $title, int $units = 0, string $unit = ''): void;

    /**
     * What is being worked on now, for example a table.
     *
     * @param string $name
     * @return void
     */
    public function item(string $name): void;

    /**
     * Report that more units are done
     *
     * @param int $units
     * @return void
     */
    public function advance(int $units): void;

    /**
     * There is more or less to do than it seemed.
     *
     * @param int $difference
     * @return void
     */
    public function resize(int $difference): void;
}
