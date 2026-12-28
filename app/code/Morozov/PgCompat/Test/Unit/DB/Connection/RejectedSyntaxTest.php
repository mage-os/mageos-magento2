<?php
declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Connection;

use Morozov\PgCompat\DB\Connection\RejectedSyntax;
use PHPUnit\Framework\TestCase;

class RejectedSyntaxTest extends TestCase
{
    public function testComparesNumberWithTextColumnAsText(): void
    {
        $line = 'LINE 1: ..."o" ON o.id = v.value';
        $error = "ERROR:  operator does not exist: bigint = character varying\n$line\n"
            . str_repeat(' ', strrpos($line, '=')) . "^\nHINT:  No operator matches";
        $this->assertSame(
            'SELECT 1 FROM "v" JOIN "o" ON o.id::text = v.value::text AND o.a = v.b',
            (new RejectedSyntax())->repair('SELECT 1 FROM "v" JOIN "o" ON o.id = v.value AND o.a = v.b', $error)
        );
    }

    public function testReadsDoubleQuotedValueAsText(): void
    {
        $this->assertSame(
            "DELETE FROM \"t\" WHERE (type = 'request' AND \"a\" = 1)",
            (new RejectedSyntax())->repair(
                'DELETE FROM "t" WHERE (type = "request" AND "a" = 1)',
                'ERROR:  column "request" does not exist'
            )
        );
    }

    public function testFindsConditionColumnWhenPostgresShortensTheLine(): void
    {
        $line = 'LINE 1: ...FROM "t" WHERE (order_incr...';
        $error = "ERROR:  argument of WHERE must be type boolean, not type integer\n$line\n"
            . str_repeat(' ', strrpos($line, 'order_incr')) . '^';
        $this->assertSame(
            'SELECT 1 FROM "t" WHERE (order_increment_id <> 0)',
            (new RejectedSyntax())->repair('SELECT 1 FROM "t" WHERE (order_increment_id)', $error)
        );
    }

    public function testReadsColumnUsedAsConditionAsNumber(): void
    {
        $line = 'LINE 1: ...FROM "t" WHERE (qty) ORDER';
        $error = "ERROR:  argument of WHERE must be type boolean, not type integer\n$line\n"
            . str_repeat(' ', strrpos($line, 'qty')) . '^';
        $this->assertSame(
            'SELECT 1 FROM "t" WHERE (qty <> 0) ORDER BY "a"',
            (new RejectedSyntax())->repair('SELECT 1 FROM "t" WHERE (qty) ORDER BY "a"', $error)
        );
        $this->assertStringContainsString(
            '::numeric, 0) <> 0)',
            (string) (new RejectedSyntax())->repair(
                'SELECT 1 FROM "t" WHERE (qty)',
                str_replace('integer', 'character varying', $error)
            )
        );
    }

    public function testLeavesOtherErrorsAlone(): void
    {
        $this->assertNull((new RejectedSyntax())->repair('SELECT "a" FROM "t"', 'ERROR:  column "a" does not exist'));
    }
}
