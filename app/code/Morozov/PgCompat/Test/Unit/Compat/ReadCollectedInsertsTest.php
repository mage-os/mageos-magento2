<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\Compat;

use Magento\Framework\App\ResourceConnection;
use Magento\Setup\Model\FixtureGenerator\SqlCollector;
use Morozov\PgCompat\Compat\Setup\ReadCollectedInserts;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;
use Morozov\PgCompat\DB\EngineResolver;
use PHPUnit\Framework\TestCase;

class ReadCollectedInsertsTest extends TestCase
{
    public function testReadsInsertsOfPostgres(): void
    {
        $plugin = $this->plugin(true, [
            ['INSERT INTO "product" ("id", "sku") VALUES (DEFAULT, ?) RETURNING "id"', [1 => 'a']],
            ['INSERT INTO "price" ("id","value") VALUES (?, 5), (?, NULL) ON CONFLICT ("id") DO UPDATE SET "value" = (1)', [7, 8]],
            ['INSERT INTO "option" ("parent") VALUES (?)', [3]],
            ['INSERT INTO "sequence_option" DEFAULT VALUES', []],
            ['SELECT 1', []],
        ]);
        $collector = $this->createStub(SqlCollector::class);
        $plugin->afterDisable($collector);
        $this->assertSame([
            [[['id' => null, 'sku' => 'a']], 'product'],
            [[['id' => 7, 'value' => '5'], ['id' => 8, 'value' => null]], 'price'],
            [[['parent' => 3, 'id' => null]], 'option'],
            [[[]], 'sequence_option'],
        ], $plugin->afterGetSql($collector, []));
    }

    public function testLeavesMysqlAlone(): void
    {
        $plugin = $this->plugin(false, []);
        $collector = $this->createStub(SqlCollector::class);
        $plugin->afterDisable($collector);
        $this->assertSame(['core'], $plugin->afterGetSql($collector, ['core']));
    }

    private function plugin(bool $isPostgres, array $queries): ReadCollectedInserts
    {
        $profiler = new \Zend_Db_Profiler(true);
        foreach ($queries as [$sql, $bind]) {
            $id = $profiler->queryStart($sql);
            $profiler->getQueryProfile($id)->bindParams($bind);
            $profiler->queryEnd($id);
        }
        $connection = $this->createStub(Postgres::class);
        $connection->method('getProfiler')->willReturn($profiler);
        $connection->method('describeTable')->willReturn(['id' => ['IDENTITY' => true], 'parent' => ['IDENTITY' => false]]);
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $engine = $this->createStub(EngineResolver::class);
        $engine->method('isPostgres')->willReturn($isPostgres);
        return new ReadCollectedInserts($engine, $resource);
    }
}
