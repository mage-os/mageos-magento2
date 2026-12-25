<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\DB\Connection;

use Morozov\PgCompat\DB\Connection\PlanCache;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PlanCacheTest extends TestCase
{
    /**
     * @var array
     */
    private array $sent = [];
    /**
     * @var \PDO
     */
    private \PDO $connection;
    /**
     * @var PlanCache
     */
    private PlanCache $cache;

    protected function setUp(): void
    {
        $this->connection = $this->createMock(\PDO::class);
        $this->connection->method('quote')->willReturnCallback(
            fn (string $value): string => "'" . str_replace("'", "''", $value) . "'"
        );
        $this->connection->method('exec')->willReturnCallback(function (string $sql): int {
            $this->sent[] = $sql;
            return 0;
        });
        $this->cache = new PlanCache();
        $this->cache->connected($this->connection, true, []);
    }

    public function testOnePlanForAllValues(): void
    {
        $name = $this->planName('SELECT a FROM t WHERE b = $1 AND c IN ($2,$3)');
        $this->assertSame(
            "PREPARE $name AS SELECT a FROM t WHERE b = $1 AND c IN ($2,$3); EXECUTE $name('it''s','x','3')",
            $this->find("SELECT a FROM t WHERE b = 'it''s' AND c IN ('x','3')")
        );
        $this->cache->succeeded();
        $this->assertSame("EXECUTE $name('?','','4')", $this->find("SELECT a FROM t WHERE b = '?' AND c IN ('','4')"));
    }

    public function testTheSameTextIsNotTakenApartAgain(): void
    {
        $sql = "SELECT a FROM t WHERE b = '1'";
        $prepare = $this->find($sql);
        $this->assertStringStartsWith('PREPARE', $prepare);
        $this->assertSame($prepare, $this->find($sql), 'Not run yet, so there is no plan');
        $this->cache->succeeded();
        $execute = $this->find($sql);
        $this->assertStringStartsWith('EXECUTE', $execute);
        $this->assertSame($execute, $this->find($sql));
        $this->cache->connected($this->connection, true, []);
        $this->assertSame($prepare, $this->find($sql), 'A new connection has no plans');
    }

    public function testTheSameTextWithOtherBoundValues(): void
    {
        $sql = 'SELECT a FROM t WHERE b = ?';
        foreach (['1', '2'] as $value) {
            $this->assertStringEndsWith("('$value')", $this->find($sql, [$value]));
            $this->cache->succeeded();
        }
    }

    public function testBoundValuesBecomeParametersToo(): void
    {
        $this->assertStringEndsWith(
            "('5','x',NULL,'1')",
            $this->find("SELECT a::text FROM t WHERE b = ? AND c = 'x' AND d = ? AND e = ?", [5, null, true])
        );
        $this->assertStringEndsWith(
            "('7','it''s','7')",
            $this->find('SELECT a::text FROM t WHERE b = :b AND c = :c OR d = :b', [':b' => 7, 'c' => "it's"])
        );
    }

    public function testANewConnectionPreparesWhatIsUsedAgain(): void
    {
        $this->cache->connected($this->connection, true);
        $this->assertNull($this->find("SELECT a FROM t WHERE b = '1'"));
        $this->assertStringStartsWith('PREPARE', $this->find("SELECT a FROM t WHERE b = '2'"));
    }

    public function testAPersistentConnectionKeepsItsStatements(): void
    {
        $name = $this->planName('SELECT a FROM t WHERE b = $1');
        $this->cache->connected($this->connection, true, [$name]);
        $this->assertSame("EXECUTE $name('1')", $this->find("SELECT a FROM t WHERE b = '1'"));
        $this->cache->connected($this->connection, true, [str_replace('pgento_', 'pgento_no_', $name)]);
        $this->assertNull($this->find("SELECT a FROM t WHERE b = '1'"));
    }

    public function testAFullConnectionStartsAgain(): void
    {
        $this->cache->connected($this->connection, true, array_map(fn (int $i) => "pgento_$i", range(1, 500)));
        $this->assertSame(['DEALLOCATE ALL'], $this->sent);
        $this->assertStringStartsWith('PREPARE', $this->find("SELECT a FROM t WHERE b = '1'"));
    }

    #[DataProvider('leftAlone')]
    public function testStatementsThatRunAsTheyAre(string $sql, array $bind = []): void
    {
        $this->assertNull($this->find($sql, $bind));
    }

    public static function leftAlone(): array
    {
        return [
            'a write' => ["UPDATE t SET a = '1'"],
            'several statements' => ["SELECT '1'; SELECT '2'"],
            'a comment' => ["SELECT 1 -- it's"],
            'a temporary table' => ['SELECT * FROM tmp_select_1a2b'],
            'a missing value' => ['SELECT a FROM t WHERE b = ?'],
            'an object' => ['SELECT a FROM t WHERE b = ?', [new \stdClass()]],
            'an escaped text' => ["SELECT E'a\\'b'"],
            'a long list' => ["SELECT a FROM t WHERE b IN ('1'" . str_repeat(",'1'", 100) . ')'],
            'a long list of numbers' => ['SELECT a FROM t WHERE b IN (1' . str_repeat(', 1', 100) . ')'],
            'the list of LongIdList' => ["SELECT a FROM t WHERE b + 0::bigint = ANY('{1,3}'::bigint[]) AND c = 'x'"],
        ];
    }

    public function testValuesThatBelongToATypeStay(): void
    {
        $this->assertStringContainsString(
            "a > \$1 - INTERVAL '1 day' AND \"it's\" = \$2;",
            $this->find("SELECT a FROM t WHERE a > '2026-01-01' - INTERVAL '1 day' AND \"it's\" = 'x'")
        );
    }

    public function testEachEntityTypeHasItsOwnPlan(): void
    {
        $this->assertStringContainsString(
            'AS SELECT a FROM t WHERE "u"."entity_type" = \'category\' AND b = $1; EXECUTE',
            $this->find("SELECT a FROM t WHERE \"u\".\"entity_type\" = 'category' AND b = '1'")
        );
        $this->assertStringContainsString(
            'AS SELECT a FROM t WHERE u.entity_type = \'product\' AND parent_entity_type = $1; EXECUTE',
            $this->find("SELECT a FROM t WHERE u.entity_type = 'product' AND parent_entity_type = 'x'")
        );
    }

    public function testIdsThatDifferFromPageToPageBecomeParameters(): void
    {
        $this->assertStringEndsWith(
            'WHERE e.entity_id = $1::integer AND "s"."store_id"= $2::integer AND t.id = $3::bigint; '
                . "EXECUTE {$this->planName('SELECT a FROM t WHERE e.entity_id = $1::integer AND "s"."store_id"= $2::integer AND t.id = $3::bigint')}"
                . '(1343,0,3000000000)',
            $this->find('SELECT a FROM t WHERE e.entity_id = 1343 AND "s"."store_id"=0 AND t.id = 3000000000')
        );
    }

    public function testAListOfIdsBecomesOneArray(): void
    {
        $this->assertStringContainsString(
            'WHERE product_id = ANY($1::integer[]) AND b <> ALL($2::bigint[]) AND c = ANY($3::integer[]); EXECUTE',
            $sql = $this->find('SELECT a FROM t WHERE product_id IN(87, 88,89) AND b NOT IN (5, 3000000000) AND c in (7)')
        );
        $this->assertStringEndsWith("('{87,88,89}','{5,3000000000}','{7}')", $sql);
        $this->cache->succeeded();
        $this->assertStringStartsWith(
            'EXECUTE',
            $this->find('SELECT a FROM t WHERE product_id IN(1) AND b NOT IN (4000000000) AND c in (3, 4, 5, 6)')
        );
    }

    /**
     * Otherwise a list of four products is another statement than a list of five, with a plan of its own.
     */
    public function testAListOfIdsInQuotesBecomesOneArrayOfTheTypeOfItsColumn(): void
    {
        $sql = $this->find(
            "SELECT a FROM t WHERE entity_id IN ('16032', '16033','16034') AND b NOT IN ('007') AND c IN ('x', '1')"
        );
        $this->assertStringContainsString(
            'WHERE entity_id = ANY($1) AND b <> ALL($2) AND c IN ($3, $4); EXECUTE',
            $sql
        );
        $this->assertStringEndsWith("('{16032,16033,16034}','{007}','x','1')", $sql);
        $this->cache->succeeded();
        $this->assertStringStartsWith(
            'EXECUTE',
            $this->find("SELECT a FROM t WHERE entity_id IN ('5') AND b NOT IN ('1', '2') AND c IN ('y', '2')")
        );
    }

    /**
     * Postgres looks for the expression of ORDER BY among the columns of SELECT DISTINCT.
     */
    public function testAValueOfAColumnIsTheSameParameterInTheOrder(): void
    {
        $sql = $this->find(
            "SELECT DISTINCT e.*, CASE WHEN n = 0 THEN p END AS m, CASE sku WHEN 'a' THEN 1 ELSE 0 END AS o"
            . " FROM e WHERE (e.store_id = 0) AND e.sku IN ('a', 'b') AND e.id = 7"
            . " ORDER BY CASE sku WHEN 'a' THEN 1 ELSE 0 END ASC, CASE WHEN n = 0 THEN p END DESC LIMIT 4"
        );
        $this->assertStringContainsString(
            'SELECT DISTINCT e.*, CASE WHEN n = $1::integer THEN p END AS m, CASE sku WHEN $2 THEN 1 ELSE 0 END AS o'
            . ' FROM e WHERE (e.store_id = $3::integer) AND e.sku IN ($4, $5) AND e.id = $6::integer'
            . ' ORDER BY CASE sku WHEN $2 THEN 1 ELSE 0 END ASC, CASE WHEN n = $1::integer THEN p END DESC LIMIT 4;',
            $sql
        );
        $this->assertStringEndsWith("(0,'a',0,'a','b',7)", $sql);
    }

    public function testAGroupedValueIsTheSameParameterAmongTheColumns(): void
    {
        $this->assertStringContainsString(
            'SELECT (a = $1::integer) AS x, COUNT(*) FROM t WHERE b = $2::integer GROUP BY (a = $1::integer);',
            $this->find('SELECT (a = 5) AS x, COUNT(*) FROM t WHERE b = 5 GROUP BY (a = 5)')
        );
    }

    public function testWithoutGroupingEveryValueIsItsOwnParameter(): void
    {
        $this->assertStringContainsString(
            'SELECT (a = $1::integer) AS x FROM t WHERE b = $2::integer ORDER BY (a = $3::integer);',
            $this->find('SELECT (a = 5) AS x FROM t WHERE b = 5 ORDER BY (a = 5)')
        );
    }

    public function testAFromInsideAnExpressionIsNotTheTables(): void
    {
        $this->assertStringContainsString(
            "SELECT DISTINCT EXTRACT(YEAR FROM d) AS y, a IS DISTINCT FROM $1 AS z, (SELECT 1 FROM u WHERE c = $2::integer)"
            . ' FROM t WHERE c = $3::integer ORDER BY a IS DISTINCT FROM $1;',
            $this->find(
                "SELECT DISTINCT EXTRACT(YEAR FROM d) AS y, a IS DISTINCT FROM 'q' AS z, (SELECT 1 FROM u WHERE c = 2)"
                . " FROM t WHERE c = 2 ORDER BY a IS DISTINCT FROM 'q'"
            )
        );
    }

    #[DataProvider('needsItsValue')]
    public function testAPatternOrARangeIsPlannedForItsValue(string $condition): void
    {
        $this->assertStringContainsString(
            '; SET LOCAL plan_cache_mode = auto; EXECUTE pgento_',
            $this->find("SELECT a FROM t WHERE $condition")
        );
    }

    public static function needsItsValue(): array
    {
        return [["path LIKE '1/2/%'"], ["name ILIKE '%bag%'"], ["created_at >= '2026-01-01'"], ["price< '5'"],
            ["qty BETWEEN '1' AND '5'"], ["sku ~ '^24'"]];
    }

    public function testOtherComparisonsUseTheKeptPlanAsItIs(): void
    {
        $this->assertStringNotContainsString(
            'SET LOCAL',
            $this->find("SELECT a FROM t WHERE b = '1' AND c <> '2' AND d != '3' AND e->>'f' = '4' AND g IN ('5')")
        );
    }

    public function testNumbersThatAreNotIdsStay(): void
    {
        $sql = 'SELECT 1 AS one, a + 2 FROM t WHERE b >= 3 AND c <> 4 AND d = 1.5 AND e = 6::bigint AND f->>7 = \'x\''
            . ' AND (g, h) IN ((8, 9)) ORDER BY 1 LIMIT 10 OFFSET 20';
        $this->assertStringContainsString(str_replace("'x'", '$1', $sql) . '; EXECUTE', $this->find($sql));
    }

    public function testCanBeSwitchedOff(): void
    {
        $this->cache->connected($this->connection, false, []);
        $this->assertNull($this->find('SELECT 1'));
    }

    public function testAStatementThatCannotBePreparedIsNotTriedAgain(): void
    {
        $name = $this->planName('SELECT a FROM t WHERE b = $1');
        $this->find("SELECT a FROM t WHERE b = '1'");
        $this->assertTrue($this->cache->failed('SQLSTATE[42P18]: Indeterminate datatype'));
        $this->cache->worksOnlyAsWritten($this->connection);
        $this->assertNull($this->find("SELECT a FROM t WHERE b = '1'"));
        $this->assertSame(['PREPARE ' . str_replace('pgento_', 'pgento_no_', $name) . ' AS SELECT 1'], $this->sent);
    }

    public function testAChangedTableIsPlannedAgain(): void
    {
        $sql = "SELECT a FROM t WHERE b = '1'";
        $this->find($sql);
        $this->cache->succeeded();
        $this->find($sql);
        $this->assertTrue($this->cache->failed('SQLSTATE[0A000]: cached plan must not change result type'));
        $this->cache->worksOnlyAsWritten($this->connection);
        $this->assertStringStartsWith('DEALLOCATE ', $this->find($sql));
        $this->cache->succeeded();
        $this->assertStringStartsWith('EXECUTE ', $this->find($sql));
    }

    public function testAPoolThatChangesConnectionsSwitchesItOff(): void
    {
        $this->find('SELECT 1');
        $this->cache->succeeded();
        $this->assertTrue($this->cache->failed('SQLSTATE[26000]: prepared statement does not exist'));
        $this->assertNull($this->find('SELECT 1'));
    }

    public function testDeadlocksAndTimeoutsAreNotRepeated(): void
    {
        $this->find('SELECT 1');
        $this->assertFalse($this->cache->failed('SQLSTATE[40P01]: Deadlock detected'));
        $this->assertFalse($this->cache->failed('SQLSTATE[55P03]: Lock not available'));
    }

    private function find(string $sql, array $bind = []): ?string
    {
        return $this->cache->find($sql, $bind, $this->connection);
    }

    private function planName(string $template): string
    {
        return 'pgento_' . hash('xxh128', $template);
    }
}
