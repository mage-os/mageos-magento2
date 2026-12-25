<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Migration;

/**
 * Hears how far the migration is.
 */
interface Progress
{
    /**
     * A new step has begun; the one before it has succeeded.
     *
     * @param int $units How much there is to do, 0 when it is not known
     * @param string $unit What is counted, for example "rows"
     */
    public function step(string $title, int $units = 0, string $unit = ''): void;

    /**
     * What is being worked on now, for example a table.
     */
    public function item(string $name): void;

    public function advance(int $units): void;

    /**
     * There is more or less to do than it seemed.
     */
    public function resize(int $difference): void;
}
