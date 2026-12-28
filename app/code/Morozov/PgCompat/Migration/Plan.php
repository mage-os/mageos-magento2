<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Migration;

/**
 * What will be done with each table.
 */
class Plan
{
    /** @var array<string, array{core: bool, create: bool, add: string[], next_id: ?int, rows: int}> Tables to copy */
    public array $copy = [];

    /** @var array<string, string> Reason by table */
    public array $skip = [];

    /** @var string[] Things to know about */
    public array $notices = [];
}
