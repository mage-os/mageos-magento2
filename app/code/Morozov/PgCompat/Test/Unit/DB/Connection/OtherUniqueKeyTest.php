<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Connection;

use Morozov\PgCompat\DB\Connection\OtherUniqueKey;
use PHPUnit\Framework\TestCase;

class OtherUniqueKeyTest extends TestCase
{
    private const ERROR = 'ERROR: duplicate key value violates unique constraint "t_pkey"';

    public function testNamesTheViolatedKeyOnce(): void
    {
        $statement = $this->createMock(\PDOStatement::class);
        $statement->method('fetchAll')->willReturn(['id']);
        $connection = $this->createMock(\PDO::class);
        $connection->method('quote')->willReturnCallback(static fn (string $value) => "'$value'");
        $connection->method('query')->willReturn($statement);

        $sql = (string) (new OtherUniqueKey())->nameViolatedKey(
            'INSERT INTO "t" ("id","sku") VALUES (1, 2) ON CONFLICT ("sku") DO UPDATE SET "sku" = EXCLUDED."sku"',
            self::ERROR,
            $connection
        );
        $this->assertStringContainsString(' ON CONFLICT ("id") DO UPDATE SET "sku"', $sql);
        $this->assertNull((new OtherUniqueKey())->nameViolatedKey($sql, self::ERROR, $connection));
    }

    public function testLeavesPlainInsertAlone(): void
    {
        $this->assertNull((new OtherUniqueKey())->nameViolatedKey(
            'INSERT INTO "t" ("id") VALUES (1)',
            self::ERROR,
            $this->createMock(\PDO::class)
        ));
    }
}
