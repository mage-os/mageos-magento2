<?php
declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\DB\Connection;

use Morozov\PgCompat\DB\Connection\NonStrictInsert;
use PHPUnit\Framework\TestCase;

class NonStrictInsertTest extends TestCase
{
    public function testStoresWhatMysqlWouldStore(): void
    {
        $insert = new NonStrictInsert();
        $sql = $insert->adjustValues(
            'INSERT INTO "t" ("website_id", "price", "at") SELECT a, b, c FROM u ON CONFLICT ("website_id") DO NOTHING',
            $this->connection()
        );
        $this->assertSame(
            'INSERT INTO "t" ("website_id", "price", "at") SELECT'
                . ' LEAST(GREATEST(COALESCE(pgcompat_source."website_id"::numeric, 0), -32767), 32767),'
                . ' (SELECT CASE WHEN n IS NOT NULL THEN LEAST(GREATEST(n, -99.99), 99.99) END'
                . ' FROM (SELECT pgcompat_source."price"::numeric AS n) AS number), pgcompat_source."at"::timestamp without time zone'
                . ' FROM (SELECT a, b, c FROM u) AS pgcompat_source ("website_id", "price", "at")'
                . ' ON CONFLICT ("website_id") DO NOTHING',
            $sql
        );
        $this->assertNull($insert->adjustValues($sql, $this->connection()), 'The same statement is not adjusted twice');
    }

    public function testTextInNumberColumnGivesTheNumberItStartsWith(): void
    {
        $this->assertMatchesRegularExpression(
            NonStrictInsert::TEXT_AS_NUMBER,
            'column "a" is of type smallint but expression is of type character varying'
        );
        $sql = (string) (new NonStrictInsert())->adjustValues(
            'INSERT INTO "t" ("price") SELECT a FROM u',
            $this->connection(),
            true
        );
        $this->assertStringContainsString('WHEN pgcompat_source."price" IS NULL THEN NULL', $sql);
        $this->assertStringContainsString('substring(pgcompat_source."price"::text from ', $sql);
    }

    public function testStoresDefaultsWhenSeveralRowsAreInserted(): void
    {
        $this->assertStringContainsString(
            'FROM (VALUES (?), (NULL)) AS pgcompat_source',
            (string) (new NonStrictInsert())->adjustValues(
                'INSERT INTO "t" ("website_id") VALUES (?), (NULL)',
                $this->connection()
            )
        );
    }

    public function testIdsOfTheNewRowsAreStillReturned(): void
    {
        $sql = (string) (new NonStrictInsert())->adjustValues(
            'INSERT INTO "t" ("website_id") VALUES (?), (NULL)' . NonStrictInsert::RETURNING . '"id"',
            $this->connection()
        );
        $this->assertStringContainsString('FROM (VALUES (?), (NULL)) AS pgcompat_source ("website_id")', $sql);
        $this->assertStringEndsWith(' RETURNING "id"', $sql);
    }

    public function testTextInsideASingleRowGivesTheNumber(): void
    {
        $this->assertMatchesRegularExpression(
            NonStrictInsert::TEXT_AS_NUMBER,
            'ERROR:  invalid input syntax for type bigint: "null"'
        );
        $sql = (string) (new NonStrictInsert())->adjustValues(
            "INSERT INTO \"t\" (website_id, at) VALUES ('null', ':)');",
            $this->connection(),
            true
        );
        $this->assertStringContainsString("FROM (VALUES ('null', ':)')) AS pgcompat_source (website_id, at)", $sql);
        $this->assertStringNotContainsString('GREATEST(COALESCE', $sql, 'NULL is still rejected in a single row');
    }

    public function testTextIsNotReadFromABoundValueOfAnUpdate(): void
    {
        $insert = new NonStrictInsert();
        $this->assertNull($insert->adjustValues('UPDATE "t" SET "price" = ? WHERE id = 1', $this->connection(), true));
        $this->assertNotNull($insert->adjustValues("UPDATE \"t\" SET \"price\" = 'a?'", $this->connection(), true));
    }

    public function testLeavesSingleRowAlone(): void
    {
        $this->assertNull(
            (new NonStrictInsert())->adjustValues('INSERT INTO "t" ("website_id") VALUES (NULL)', $this->connection())
        );
    }

    public function testKeepsUpdatedValuesInRange(): void
    {
        $sql = 'UPDATE "t" AS "i" SET "price" = i.price + GREATEST(io.a, io.b), "at" = "io"."at"'
            . ' FROM "o" AS "io" WHERE (i.id = io.id)';
        $adjusted = (string) (new NonStrictInsert())->adjustValues($sql, $this->connection());
        $this->assertStringContainsString(
            'FROM (SELECT (i.price + GREATEST(io.a, io.b))::numeric AS n) AS number), "at" = ("io"."at")',
            $adjusted
        );
        $this->assertStringContainsString(' FROM "o" AS "io" WHERE (i.id = io.id)', $adjusted);
        $this->assertNull((new NonStrictInsert())->adjustValues($adjusted, $this->connection()));
    }

    private function connection(): \PDO
    {
        $statement = $this->createStub(\PDOStatement::class);
        $statement->method('fetchAll')->willReturn([
            ['website_id', 'smallint', 1],
            ['price', 'numeric(4,2)', 0],
            ['at', 'timestamp without time zone', 0],
        ]);
        $connection = $this->createStub(\PDO::class);
        $connection->method('query')->willReturn($statement);
        return $connection;
    }
}
