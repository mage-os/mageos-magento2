<?php

declare(strict_types=1);

// phpcs:disable Magento2.Commenting.ClassPropertyPHPDocFormatting -- the rule does not know combined types

namespace Morozov\PgCompat\Test\Unit\Console;

use Morozov\PgCompat\Console\MigrationHeader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;

class MigrationHeaderTest extends TestCase
{
    /**
     * @var string|false
     */
    private string|false $columns;

    protected function setUp(): void
    {
        $this->columns = getenv('COLUMNS');
    }

    protected function tearDown(): void
    {
        putenv($this->columns === false ? 'COLUMNS' : 'COLUMNS=' . $this->columns);
    }

    public function testElephantIsDrawnWithAllItsBackslashes(): void
    {
        $text = $this->show(100, true);
        self::assertStringContainsString('(     / __    _\    )     PostGento ', $text);
        self::assertStringContainsString('     \/ <//|  |\\\\>', $text);
        self::assertMatchesRegularExpression('/ {4}MySQL 8\.4\n.* {4}↓\n.* {4}Postgres 18\n/', $text);
    }

    public function testNarrowTerminalGetsOneLine(): void
    {
        self::assertSame("\n  PostGento   MySQL 8.4  →  Postgres 18\n", $this->show(36, true));
    }

    public function testLogGetsOneLine(): void
    {
        self::assertSame("\n  PostGento   MySQL 8.4  →  Postgres 18\n", $this->show(100, false));
    }

    private function show(int $columns, bool $isTerminal): string
    {
        putenv('COLUMNS=' . $columns);
        $output = new BufferedOutput(OutputInterface::VERBOSITY_NORMAL, $isTerminal);
        (new MigrationHeader($output))->show('MySQL 8.4', 'Postgres 18');
        return (string) preg_replace('/\e\[[\d;]*[A-Za-z]/', '', $output->fetch());
    }
}
