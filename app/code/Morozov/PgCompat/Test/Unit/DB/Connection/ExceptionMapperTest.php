<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Connection;

use Magento\Framework\DB\Adapter\ConnectionException;
use Magento\Framework\DB\Adapter\DeadlockException;
use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\DB\Adapter\LockWaitException;
use Magento\Framework\DB\Adapter\TableNotFoundException;
use Morozov\PgCompat\DB\Connection\ExceptionMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ExceptionMapperTest extends TestCase
{
    #[DataProvider('sqlstateProvider')]
    public function testMapsSqlstate(string $sqlstate, string $expectedClass): void
    {
        $pdo = new \PDOException('fail');
        $pdo->errorInfo = [$sqlstate, null, null];
        $mapped = (new ExceptionMapper())->map($pdo);
        $this->assertInstanceOf($expectedClass, $mapped);
        $this->assertSame('fail', $mapped->getMessage());
        $this->assertSame($pdo, $mapped->getPrevious());
    }

    public static function sqlstateProvider(): array
    {
        return [
            'duplicate' => ['23505', DuplicateException::class],
            'deadlock' => ['40P01', DeadlockException::class],
            'lock' => ['55P03', LockWaitException::class],
            'missing table' => ['42P01', TableNotFoundException::class],
            'connection' => ['08006', ConnectionException::class],
            'admin shutdown' => ['57P01', ConnectionException::class],
        ];
    }

    public function testMapsPdoOnPrevious(): void
    {
        $pdo = new \PDOException('dup');
        $pdo->errorInfo = ['23505', null, null];
        $outer = new \RuntimeException('wrap', 0, $pdo);
        $mapped = (new ExceptionMapper())->map($outer);
        $this->assertInstanceOf(DuplicateException::class, $mapped);
    }

    public function testUnknownSqlstateIsUnchanged(): void
    {
        $pdo = new \PDOException('other');
        $pdo->errorInfo = ['99999', null, null];
        $this->assertSame($pdo, (new ExceptionMapper())->map($pdo));
    }

    public function testNonPdoIsUnchanged(): void
    {
        $e = new \RuntimeException('x');
        $this->assertSame($e, (new ExceptionMapper())->map($e));
    }

    public function testEmptyErrorInfoIsUnchanged(): void
    {
        $pdo = new \PDOException('x');
        $pdo->errorInfo = [];
        $this->assertSame($pdo, (new ExceptionMapper())->map($pdo));
    }
}
