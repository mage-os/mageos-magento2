<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB;

use Magento\Framework\DB\LoggerInterface;
use Magento\Framework\DB\SelectFactory;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres as PdoPostgres;
use Morozov\PgCompat\DB\Adapter\Pdo\PostgresFactory;
use Morozov\PgCompat\DB\Postgres;
use PHPUnit\Framework\TestCase;

class PostgresResourceTest extends TestCase
{
    public function testRequiresHost(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Postgres([], $this->createMock(PostgresFactory::class));
    }

    public function testRejectsSeparatePort(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Postgres(['host' => 'db', 'port' => 5432], $this->createMock(PostgresFactory::class));
    }

    public function testGetConnectionCreatesAdapterAndSetsProfiler(): void
    {
        $adapter = $this->createMock(PdoPostgres::class);
        $profiler = $this->createMock(\Magento\Framework\DB\Profiler::class);
        $profiler->expects($this->once())->method('setType')->with('pdo_postgres');
        $profiler->expects($this->once())->method('setHost')->with('db');
        $adapter->method('getProfiler')->willReturn($profiler);

        $factory = $this->createMock(PostgresFactory::class);
        $logger = $this->createMock(LoggerInterface::class);
        $selectFactory = $this->createMock(SelectFactory::class);
        $factory->expects($this->once())
            ->method('create')
            ->with(PdoPostgres::class, $this->arrayHasKey('host'), $logger, $selectFactory)
            ->willReturn($adapter);

        $resource = new Postgres(['host' => 'db', 'active' => 'false'], $factory);
        $this->assertSame($adapter, $resource->getConnection($logger, $selectFactory));
    }
}
