<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Connection;

use Morozov\PgCompat\DB\Connection\StatementGuard;
use PHPUnit\Framework\TestCase;

class StatementGuardTest extends TestCase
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
     * @var StatementGuard
     */
    private StatementGuard $guard;

    protected function setUp(): void
    {
        $this->connection = $this->createMock(\PDO::class);
        $this->connection->method('exec')->willReturnCallback(function (string $sql): int {
            $this->sent[] = $sql;
            return 0;
        });
        $this->guard = new StatementGuard();
        $this->guard->begin();
    }

    public function testReadingAndASingleWriteCostNothing(): void
    {
        $this->execute('SELECT 1', '(SELECT 2) UNION (SELECT 3)', 'UPDATE t SET a = 1');
        $this->assertSame([], $this->sent);
    }

    public function testASavepointIsSetOnlyAfterAChange(): void
    {
        $this->execute('INSERT INTO t VALUES (1)', 'SELECT 1', 'SELECT 2', 'DELETE FROM t', 'SELECT 3');
        $this->assertSame(
            ['SAVEPOINT magento_q1', 'RELEASE SAVEPOINT magento_q1; SAVEPOINT magento_q2'],
            $this->sent
        );
    }

    public function testLockedRowsCountAsAChange(): void
    {
        $this->execute('SELECT a FROM t FOR UPDATE', 'SELECT 1');
        $this->assertSame(['SAVEPOINT magento_q1'], $this->sent);
    }

    public function testAnErrorGoesBackToTheLastSavepointOrToTheBeginning(): void
    {
        $this->guard->before($this->connection);
        $this->guard->failed($this->connection);
        $this->execute('INSERT INTO t VALUES (1)');
        $this->guard->before($this->connection);
        $this->guard->failed($this->connection);
        $this->assertSame(
            ['ROLLBACK AND CHAIN', 'SAVEPOINT magento_q1', 'ROLLBACK TO SAVEPOINT magento_q1'],
            $this->sent
        );
    }

    public function testDoesNotReleaseOverASavepointOfSomebodyElse(): void
    {
        $this->execute('INSERT INTO t VALUES (1)', 'SELECT 1');
        $this->guard->forget();
        $this->execute('SELECT 1');
        $this->assertSame(['SAVEPOINT magento_q1', 'SAVEPOINT magento_q2'], $this->sent);
    }

    private function execute(string ...$statements): void
    {
        foreach ($statements as $sql) {
            $this->guard->before($this->connection);
            $this->guard->succeeded($sql);
        }
    }
}
