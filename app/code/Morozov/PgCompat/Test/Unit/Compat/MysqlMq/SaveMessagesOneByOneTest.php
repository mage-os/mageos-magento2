<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\Compat\MysqlMq;

use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\MysqlMq\Model\ResourceModel\Queue;
use Morozov\PgCompat\Compat\MysqlMq\SaveMessagesOneByOne;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;
use PHPUnit\Framework\TestCase;

class SaveMessagesOneByOneTest extends TestCase
{
    public function testEachMessageKeepsItsOwnId(): void
    {
        $queue = $this->createMock(Queue::class);
        $queue->method('getConnection')->willReturn($this->createMock(Postgres::class));
        $queue->method('saveMessage')->willReturnMap([['topic', 'a', 5], ['topic', 'b', 8]]);
        $proceed = fn () => $this->fail('Core must not save the messages again');
        $this->assertSame([5, 8], (new SaveMessagesOneByOne())->aroundSaveMessages($queue, $proceed, 'topic', ['a', 'b']));
    }

    public function testMysqlIsLeftAlone(): void
    {
        $queue = $this->createMock(Queue::class);
        $queue->method('getConnection')->willReturn($this->createMock(Mysql::class));
        $queue->expects($this->never())->method('saveMessage');
        $this->assertSame(
            [1, 2],
            (new SaveMessagesOneByOne())->aroundSaveMessages($queue, static fn () => [1, 2], 'topic', ['a', 'b'])
        );
    }
}
