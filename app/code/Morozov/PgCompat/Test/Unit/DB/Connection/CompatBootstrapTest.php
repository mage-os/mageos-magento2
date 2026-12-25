<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Connection;

use Morozov\PgCompat\DB\Connection\CompatBootstrap;
use PHPUnit\Framework\TestCase;

class CompatBootstrapTest extends TestCase
{
    /**
     * @var string[]
     */
    private array $executed = [];

    public function testCreatesFunctionsOnceAndThenRemembersTheVersion(): void
    {
        $bootstrap = new CompatBootstrap();
        $bootstrap->ensure($this->connection('', []), static fn () => null);

        $this->assertTrue($bootstrap->isReady());
        $sql = implode("\n", $this->executed);
        $this->assertStringContainsString('CREATE EXTENSION IF NOT EXISTS citext', $sql);
        $this->assertStringContainsString('find_in_set(text, text)', $sql);
        $this->assertStringContainsString('get_lock(name text, timeout integer)', $sql);
        $this->assertSame(1, preg_match("/COMMENT ON FUNCTION utc_timestamp\(\) IS '(\w+)'/", $sql, $version));

        $this->executed = [];
        (new CompatBootstrap())->ensure($this->connection($version[1], []), static fn () => null);
        $this->assertSame([], $this->executed, 'An up-to-date database is only read');
    }

    public function testConvertsColumnsThatMysqlComparesWithoutCase(): void
    {
        $changed = [];
        (new CompatBootstrap())->ensure(
            $this->connection('', [['customer_entity', 'email', 'character varying(255)']]),
            static function (string $table) use (&$changed) {
                $changed[] = $table;
            }
        );

        $this->assertSame(['customer_entity'], $changed);
        $this->assertContains('ALTER TABLE "customer_entity" ALTER COLUMN "email" TYPE citext', $this->executed);
        $this->assertContains('COMMENT ON COLUMN "customer_entity"."email" IS \'varchar(255)\'', $this->executed);
    }

    public function testMissingPermissionIsReported(): void
    {
        $connection = $this->createStub(\PDO::class);
        $connection->method('query')->willThrowException(new \PDOException('permission denied'));
        $bootstrap = new CompatBootstrap();

        try {
            $bootstrap->ensure($connection, static fn () => null);
            $this->fail('An exception was expected');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('permission denied', $e->getMessage());
            $this->assertFalse($bootstrap->isReady());
        }
    }

    private function connection(string $version, array $pending): \PDO
    {
        $statement = $this->createStub(\PDOStatement::class);
        $statement->method('fetchColumn')->willReturn($version);
        $statement->method('fetchAll')->willReturn($pending);
        $statement->method('fetch')->willReturn([$version, $pending ? 1 : 0]);
        $connection = $this->createStub(\PDO::class);
        $connection->method('query')->willReturn($statement);
        $connection->method('exec')->willReturnCallback(function (string $sql) {
            $this->executed[] = $sql;
            return 0;
        });
        return $connection;
    }
}
