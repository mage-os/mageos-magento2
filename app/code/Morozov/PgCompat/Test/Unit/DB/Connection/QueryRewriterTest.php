<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\DB\Connection;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Morozov\PgCompat\DB\Connection\QueryRewriter;
use Morozov\PgCompat\DB\Dialect\MysqlSyntax;
use Morozov\PgCompat\DB\Dialect\UpsertBuilder;
use PHPUnit\Framework\TestCase;

class QueryRewriterTest extends TestCase
{
    /**
     * @var QueryRewriter
     */
    private QueryRewriter $rewriter;

    /**
     * @var AdapterInterface
     */
    private AdapterInterface $adapter;

    protected function setUp(): void
    {
        $this->adapter = $this->createMock(AdapterInterface::class);
        $this->rewriter = new QueryRewriter(new UpsertBuilder(), new MysqlSyntax());
    }

    public function testUniqueChecksToggleIsSkipped(): void
    {
        foreach ([
            'SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0',
            'SET UNIQUE_CHECKS=IF(@OLD_UNIQUE_CHECKS=0, 0, 1)',
        ] as $sql) {
            $this->assertSame('SELECT 1', $this->rewriter->rewrite($sql, $this->adapter));
        }
    }

    public function testExplainAnswersWithTheRowsColumnOfMysql(): void
    {
        $this->adapter->method('quote')->willReturnCallback(static fn ($value) => "'" . $value . "'");
        $this->assertSame(
            "SELECT * FROM pgcompat_explain('SELECT id FROM t')",
            $this->rewriter->rewrite('EXPLAIN SELECT id FROM t', $this->adapter)
        );
    }

    public function testShowVariablesIsNotRewritten(): void
    {
        $sql = 'SHOW VARIABLES LIKE "max_allowed_packet"';
        $this->assertSame($sql, $this->rewriter->rewrite($sql, $this->adapter));
    }

    public function testOptimizeTableUpdatesTheStatistics(): void
    {
        $this->adapter->method('quoteIdentifier')->willReturnCallback(static fn ($name) => '"' . $name . '"');
        $this->assertSame('ANALYZE "t"', $this->rewriter->rewrite('OPTIMIZE TABLE `t`', $this->adapter));
    }

    public function testCurrentUserIsTheDefinerOfEveryTrigger(): void
    {
        $this->assertSame(
            'SELECT CURRENT_USER',
            $this->rewriter->rewrite('SELECT CURRENT_USER()', $this->adapter)
        );
        $this->assertStringContainsString(
            'CURRENT_USER AS "DEFINER"',
            $this->rewriter->rewrite('SELECT "DEFINER" FROM "information_schema"."TRIGGERS"', $this->adapter)
        );
    }

    public function testRecreatingTheDatabaseClearsTheSchema(): void
    {
        $this->assertSame(
            [QueryRewriter::CLEAR_DATABASE, 'CREATE SCHEMA IF NOT EXISTS public'],
            [
                $this->rewriter->rewrite('DROP DATABASE IF EXISTS "shop"', $this->adapter),
                $this->rewriter->rewrite('CREATE DATABASE IF NOT EXISTS "shop"', $this->adapter),
            ]
        );
    }

    public function testOnlyTheNamedColumnsAreUpdatedForARepeatedKey(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('describeTable')->with('t')->willReturn(['code' => [], 'qty' => [], 'small' => []]);
        $adapter->method('getIndexList')->willReturn([['INDEX_TYPE' => 'unique', 'COLUMNS_LIST' => ['code']]]);
        $this->assertSame(
            'INSERT INTO "t" ("code", "qty") VALUES (?, ?) ON CONFLICT ("code") DO UPDATE SET'
                . ' "qty" = "t"."qty" + EXCLUDED."qty", "small" = COALESCE("t"."small", 1)',
            $this->rewriter->rewrite(
                'INSERT INTO `t` (`code`, `qty`) VALUES (?, ?)'
                . ' ON duplicate KEY UPDATE `qty` = `qty` + VALUES(`qty`), t.small = COALESCE(small, 1);',
                $adapter
            )
        );
    }

    public function testIgnoredInsertMayUseBackticks(): void
    {
        $this->assertSame(
            'INSERT INTO "t" ("code") VALUES (?) ON CONFLICT DO NOTHING',
            $this->rewriter->rewrite('INSERT IGNORE INTO `t` (`code`) VALUES (?);', $this->createMock(AdapterInterface::class))
        );
    }

    public function testEmptyIdComparisonIsNotRewritten(): void
    {
        $sql = "SELECT * FROM quote WHERE entity_id=''";
        $this->assertSame($sql, $this->rewriter->rewrite($sql, $this->adapter));
    }
}
