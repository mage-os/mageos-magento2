<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Connection;

use Morozov\PgCompat\DB\Connection\RepeatedRows;
use PHPUnit\Framework\TestCase;

class RepeatedRowsTest extends TestCase
{
    public function testKeepsTheLastRowForEachKey(): void
    {
        $sql = 'INSERT INTO "t" ("id", "v") VALUES (?, ?), (?, ?) ON CONFLICT ("id") DO UPDATE SET "v" = EXCLUDED."v"';
        $this->assertSame(
            'INSERT INTO "t" ("id", "v") SELECT DISTINCT ON (s."id") s."id"::integer, s."v"::text FROM (SELECT r.*,'
                . ' row_number() OVER () FROM (VALUES (?, ?), (?, ?)) AS r) AS s ("id", "v", pgcompat_row)'
                . ' ORDER BY s."id", s.pgcompat_row DESC ON CONFLICT ("id") DO UPDATE SET "v" = EXCLUDED."v"',
            (new RepeatedRows())->keepLast($sql, $this->connection())
        );
    }

    public function testOtherStatementsAreLeftAlone(): void
    {
        $this->assertNull((new RepeatedRows())->keepLast('UPDATE t SET a = 1', $this->connection()));
    }

    private function connection(): \PDO
    {
        $statement = $this->createMock(\PDOStatement::class);
        $statement->method('fetchAll')->willReturn(['id' => 'integer', 'v' => 'text']);
        $connection = $this->createMock(\PDO::class);
        $connection->method('query')->willReturn($statement);
        $connection->method('quote')->willReturnCallback(static fn (string $value) => "'$value'");
        return $connection;
    }
}
