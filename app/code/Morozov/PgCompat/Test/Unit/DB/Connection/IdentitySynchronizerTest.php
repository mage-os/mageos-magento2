<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Connection;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Morozov\PgCompat\DB\Connection\IdentitySynchronizer;
use PHPUnit\Framework\TestCase;

class IdentitySynchronizerTest extends TestCase
{
    /**
     * @var IdentitySynchronizer
     */
    private IdentitySynchronizer $sync;

    protected function setUp(): void
    {
        $this->sync = new IdentitySynchronizer();
    }

    public function testSyncAfterInsertIgnoresNonInsert(): void
    {
        $pdo = $this->createMock(\PDO::class);
        $pdo->expects($this->never())->method('exec');
        $adapter = $this->createMock(AdapterInterface::class);
        $this->sync->syncAfterInsert($pdo, $adapter, 'UPDATE "t" SET a = 1');
    }

    public function testSyncAfterInsertBumpsIdentitySequence(): void
    {
        $pdo = $this->createMock(\PDO::class);
        $pdo->expects($this->once())->method('exec')->with($this->stringContains('setval'));
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('describeTable')->willReturn([
            'entity_id' => ['IDENTITY' => true],
            'sku' => ['IDENTITY' => false],
        ]);
        $adapter->method('quote')->willReturnCallback(static fn ($v) => "'" . $v . "'");
        $adapter->method('quoteIdentifier')->willReturnCallback(static fn ($v) => '"' . $v . '"');
        $this->sync->syncAfterInsert(
            $pdo,
            $adapter,
            'INSERT INTO "catalog_product_entity" (entity_id, sku) VALUES (1, \'x\')'
        );
    }

    public function testCopyOfWholeRowsBumpsIdentitySequence(): void
    {
        $pdo = $this->createMock(\PDO::class);
        $pdo->expects($this->once())->method('exec')->with($this->stringContains('setval'));
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('describeTable')->willReturn(['id' => ['IDENTITY' => true], 'name' => []]);
        $this->sync->syncAfterInsert($pdo, $adapter, 'INSERT INTO "t_tmp" SELECT "t".* FROM "t"');
    }

    public function testResolveLastInsertIdFromSequence(): void
    {
        $statement = $this->createMock(\PDOStatement::class);
        $statement->method('fetchColumn')->willReturn('9');
        $pdo = $this->createMock(\PDO::class);
        $pdo->expects($this->once())->method('query')
            ->with("SELECT currval(pg_get_serial_sequence('t', 'entity_id'))")
            ->willReturn($statement);
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('quote')->willReturnCallback(static fn ($v) => "'" . $v . "'");

        $this->assertSame('9', $this->sync->resolveLastInsertId($pdo, $adapter, '"t"', 'entity_id'));
    }

    public function testResolveLastInsertIdFallsBackToLastvalThenZero(): void
    {
        $pdo = $this->createMock(\PDO::class);
        $pdo->method('query')->willThrowException(new \RuntimeException('no seq'));
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('describeTable')->willReturn(['entity_id' => ['IDENTITY' => true]]);
        $adapter->method('quote')->willReturnCallback(static fn ($v) => "'" . $v . "'");
        $this->assertSame('0', $this->sync->resolveLastInsertId($pdo, $adapter, 't', null));
    }

    public function testReadsTheIdFromTheAnswerOnlyWhenTheDatabaseGivesIt(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('describeTable')->willReturn(['id' => ['IDENTITY' => true], 'code' => []]);
        $column = fn (string $sql) => $this->sync->generatedColumn($adapter, $sql);
        $this->assertSame('id', $column('INSERT INTO "t" ("code") VALUES (?)'));
        $this->assertSame('id', $column('INSERT INTO t (code, parent_id) VALUES (?, ?)'));
        $this->assertNull($column('INSERT INTO "t" ("id","code") VALUES (?, ?)'));
        $this->assertNull($column('INSERT INTO "t" ("code") VALUES (?) ON CONFLICT DO NOTHING'));
        $this->assertNull($column('INSERT INTO "t" ("code") VALUES (?) RETURNING "id"'));
        $this->assertNull($column('INSERT INTO "t" ("code") SELECT "code" FROM "o"'));
    }
}
