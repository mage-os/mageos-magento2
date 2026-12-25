<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\Migration;

use Morozov\PgCompat\Migration\Totals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TotalsTest extends TestCase
{
    #[DataProvider('types')]
    public function testWhatIsComparedDependsOnTheType(string $type, string $expected): void
    {
        self::assertSame($expected, Totals::kind($type));
    }

    public static function types(): array
    {
        return [
            ['integer', Totals::SUM],
            ['numeric', Totals::SUM],
            ['character varying', Totals::TEXT],
            ['citext', Totals::TEXT],
            ['bytea', Totals::BYTES],
            ['timestamp without time zone', Totals::DATE],
            ['real', Totals::COUNT],
        ];
    }

    public function testZerosAfterThePointAreNotADifference(): void
    {
        self::assertSame([], Totals::differences(['2', '10.5000', null], ['2', '10.5', null], ['price', 'cost']));
        self::assertSame([], Totals::differences(['2', '10.0000'], ['2', '10'], ['price']));
    }

    public function testDifferencesAreNamed(): void
    {
        self::assertSame(
            ['number of rows: 100 in MySQL, 10 in Postgres', 'price: NULL in MySQL, 0 in Postgres'],
            Totals::differences(['100', null], ['10', '0'], ['price'])
        );
    }
}
