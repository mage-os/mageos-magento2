<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Adapter\Pdo;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\ObjectManagerInterface;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;
use Morozov\PgCompat\DB\Adapter\Pdo\PostgresFactory;
use PHPUnit\Framework\TestCase;

class PostgresFactoryTest extends TestCase
{
    public function testCreateRejectsNonAdapter(): void
    {
        $om = $this->createMock(ObjectManagerInterface::class);
        $this->expectException(\InvalidArgumentException::class);
        (new PostgresFactory($om))->create(\stdClass::class, []);
    }

    public function testCreatePassesConfigAndLoggerAndKeepsPostgresSelects(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $om = $this->createMock(ObjectManagerInterface::class);
        $logger = $this->createMock(\Magento\Framework\DB\LoggerInterface::class);
        $selectFactory = $this->createMock(\Magento\Framework\DB\SelectFactory::class);
        $om->expects($this->once())
            ->method('create')
            ->with(
                Postgres::class,
                $this->callback(static function (array $args) use ($logger) {
                    return $args['config'] === ['host' => 'db']
                        && $args['logger'] === $logger
                        && !isset($args['selectFactory']);
                })
            )
            ->willReturn($adapter);

        $created = (new PostgresFactory($om))->create(Postgres::class, ['host' => 'db'], $logger, $selectFactory);
        $this->assertSame($adapter, $created);
    }
}
