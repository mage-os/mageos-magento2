<?php
declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\DB\Connection;

use Morozov\PgCompat\DB\Connection\NumberComparison;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NumberComparisonTest extends TestCase
{
    #[DataProvider('queries')]
    public function testReadsRejectedTextAsNumber(
        string $sql,
        array $bind,
        string $value,
        string $line,
        string $expectedSql,
        array $expectedBind
    ): void {
        $this->assertSame(
            [$expectedSql, $expectedBind],
            (new NumberComparison())->withNumber($sql, $bind, $this->error($value, $line))
        );
    }

    public static function queries(): array
    {
        return [
            'named bind' => [
                'SELECT a FROM t WHERE (id = :id) AND name = :name',
                [':id' => '', 'name' => ''],
                '',
                "SELECT a FROM t WHERE (id = ^'') AND name = ''",
                'SELECT a FROM t WHERE (id = 0) AND name = :name',
                ['name' => ''],
            ],
            'positional bind' => [
                'SELECT a FROM t WHERE name = ? AND "t"."id" = ?',
                ['', 'secret'],
                'secret',
                '..."t"."id" = ^\'secret\'',
                'SELECT a FROM t WHERE name = ? AND "t"."id" = 0',
                [''],
            ],
            'list' => [
                "SELECT a FROM t WHERE \"t\".\"id\" IN('', '4')",
                [],
                '',
                "...WHERE \"t\".\"id\" IN(^'', '4')",
                "SELECT a FROM t WHERE \"t\".\"id\" IN(0, '4')",
                [],
            ],
            'leading number' => [
                "SELECT a FROM t WHERE id='12abc'",
                [],
                '12abc',
                "SELECT a FROM t WHERE id=^'12abc'",
                'SELECT a FROM t WHERE id=12',
                [],
            ],
        ];
    }

    public function testLeavesWritesAndOtherErrorsAlone(): void
    {
        $number = new NumberComparison();
        $error = $this->error('', "DELETE FROM t WHERE id = ^''");
        $this->assertNull($number->withNumber("DELETE FROM t WHERE id = ''", [], $error));
        $this->assertNull($number->withNumber("SELECT 1 FROM t WHERE at = ''", [], 'invalid input syntax for type date: ""'));
    }

    /**
     * The message Postgres gives; ^ in $line marks the rejected value.
     */
    private function error(string $value, string $line): string
    {
        $label = 'LINE 1: ';
        return 'SQLSTATE[22P02]: 7 ERROR:  invalid input syntax for type smallint: "' . $value . "\"\n"
            . $label . str_replace('^', '', $line) . "\n"
            . str_repeat(' ', strlen($label) + strpos($line, '^')) . '^, query was: ...';
    }
}
