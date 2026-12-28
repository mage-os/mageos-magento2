<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\DB\Dialect;

use Morozov\PgCompat\DB\Dialect\MysqlSyntax;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MysqlSyntaxTest extends TestCase
{
    #[DataProvider('statements')]
    public function testToPostgres(string $mysql, string $postgres): void
    {
        $this->assertSame($postgres, (new MysqlSyntax())->toPostgres($mysql));
    }

    public static function statements(): array
    {
        $quotedOnly = "SELECT 'a `b` LIKE ''x'' REGEXP INTERVAL 1 DAY', \"LIKE\" FROM t";
        return [
            'quoted text is not changed' => [$quotedOnly, $quotedOnly],
            'identifiers' => ["SELECT `a`.`b` FROM `t` WHERE c = '`'", "SELECT \"a\".\"b\" FROM \"t\" WHERE c = '`'"],
            'like' => ["a LIKE 'x%' OR b NOT LIKE ?", "a::text ILIKE 'x%' OR b::text NOT ILIKE ?"],
            'empty text in double quotes' => ['a != ""', "a != ''"],
            'blank text in double quotes' => ['CONCAT_WS(" ", a, "b")', "CONCAT_WS(' ', a, \"b\")"],
            'find in set as a condition' => [
                "SELECT a FROM t WHERE (is_active = 1) AND (FIND_IN_SET('3', ids)) ORDER BY a",
                "SELECT a FROM t WHERE (is_active = 1) AND (FIND_IN_SET('3', ids) > 0) ORDER BY a",
            ],
            'several find in set' => [
                "WHERE (a IS NULL OR (FIND_IN_SET('x', `b`) AND NOT FIND_IN_SET(LOWER('y'), `b`)))",
                "WHERE (a IS NULL OR (FIND_IN_SET('x', \"b\") > 0 AND NOT FIND_IN_SET(LOWER('y'), \"b\") > 0))",
            ],
            'find in set as a number' => [
                "SELECT FIND_IN_SET('x', b) FROM t WHERE FIND_IN_SET('x', b) > 1 AND IF(FIND_IN_SET('x', b), 1, 0) = 1",
                "SELECT FIND_IN_SET('x', b) FROM t WHERE FIND_IN_SET('x', b) > 1 AND IF(FIND_IN_SET('x', b), 1, 0) = 1",
            ],
            'date in double quotes' => ['a < "2025-12-23 01:44:05"', "a < '2025-12-23 01:44:05'"],
            'zero date' => [
                "a > '0000-00-00 00:00:00' OR b = '0000-00-00' OR c = 'since 0000-00-00'",
                "a > '1970-01-01 00:00:00' OR b = '1970-01-01 00:00:00' OR c = 'since 0000-00-00'",
            ],
            'update with a join' => [
                'UPDATE `a` INNER JOIN `b` AS `x` ON x.id = `a`.`id` SET `a`.`v` = COALESCE(x.v, x.w = 1), a.w = 2',
                'UPDATE "a" SET "v" = COALESCE(x.v, x.w = 1), w = 2 FROM "b" AS "x" WHERE (x.id = "a"."id")',
            ],
            'update with a joined select' => [
                "update a t join (select max(v) as v from b where id in (1, 2)) s on s.id = t.id set t.v = s.v where t.id > 5",
                'UPDATE a AS t SET v = s.v FROM (select max(v) as v from b where id in (1, 2)) s WHERE (s.id = t.id) AND (t.id > 5)',
            ],
            'update without a join' => ["UPDATE a SET b = 'x JOIN y ON z SET'", "UPDATE a SET b = 'x JOIN y ON z SET'"],
            'update with a left join' => ['UPDATE a LEFT JOIN b ON c = d SET a.c = 1', 'UPDATE a LEFT JOIN b ON c = d SET a.c = 1'],
            'like binary' => ["a LIKE BINARY 'x%'", "a LIKE 'x%'"],
            'create table like' => ['CREATE TABLE "a" (LIKE "b" INCLUDING ALL)', 'CREATE TABLE "a" (LIKE "b" INCLUDING ALL)'],
            'regexp' => ["a REGEXP 'x' AND b NOT REGEXP 'y'", "a ~* 'x' AND b !~* 'y'"],
            'binary regexp' => ["(BINARY path REGEXP '^a')", "(path ~ '^a')"],
            'interval' => ['UTC_TIMESTAMP() - INTERVAL 1 DAY', "UTC_TIMESTAMP() - INTERVAL '1 DAY'"],
            'delete limit' => [
                'DELETE FROM `t_cl` WHERE version_id < 3 LIMIT 100',
                'DELETE FROM "t_cl" WHERE ctid = ANY (ARRAY(SELECT ctid FROM "t_cl" WHERE version_id < 3 LIMIT 100))',
            ],
            'insert ignore' => ['INSERT IGNORE INTO t (a) VALUES (?)', 'INSERT INTO t (a) VALUES (?) ON CONFLICT DO NOTHING'],
            'match with a mode' => [
                "MATCH (title, content) AGAINST ('a b' IN BOOLEAN MODE)",
                "(to_tsvector('simple', concat_ws(' ', title, content)) @@ CAST(replace(CAST("
                    . "plainto_tsquery('simple', 'a b') AS text), '&', '|') AS tsquery))",
            ],
        ];
    }

    #[DataProvider('searches')]
    public function testSearchFindsPartOfAValue(string $text, string $condition): void
    {
        $this->assertSame(
            'SELECT * FROM t WHERE (' . $condition . ')',
            (new MysqlSyntax())->toPostgres("SELECT * FROM t WHERE (MATCH(`m`.a,`m`.b) AGAINST($text))")
        );
    }

    public static function searches(): array
    {
        $word = static fn (string $pattern) => "(\"m\".a::text ILIKE $pattern OR \"m\".b::text ILIKE $pattern)";
        return [
            'email as core sends it' => ["'gmail\\_com'", '(' . $word("'%gmail_com%'") . ')'],
            'all words' => ["'John  Smith'", '(' . $word("'%John%'") . ' AND ' . $word("'%Smith%'") . ')'],
            'wildcards are searched as they are' => ["'5%_\\'", '(' . $word("'%5\\%\\_\\\\%'") . ')'],
            'quotes stay quoted' => ["'O''Neil'", '(' . $word("'%O''Neil%'") . ')'],
            'placeholders in the text are not replaced' => ["'\x010\x01'", '(' . $word("'%\x010\x01%'") . ')'],
            'nothing to search' => ["' '", '(FALSE)'],
        ];
    }

    public function testAddressIsSearchedByTheBeginningOfAWord(): void
    {
        $this->assertSame(
            "SELECT 1 FROM t WHERE ((name::text ILIKE '%O''N\\\\%'"
                . " OR to_tsvector('simple', billing_address::text) @@ to_tsquery('simple', '''O''''N\\\\'':*')))",
            (new MysqlSyntax())->toPostgres("SELECT 1 FROM t WHERE MATCH(name,billing_address) AGAINST('O''N\\')")
        );
    }

    public function testLongValuesAreRead(): void
    {
        $value = str_repeat("''\\x", 300000);
        $this->assertSame("SELECT \"a\", '$value'", (new MysqlSyntax())->toPostgres("SELECT `a`, '$value'"));
    }
}
