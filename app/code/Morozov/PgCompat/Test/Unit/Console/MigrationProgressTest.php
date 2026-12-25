<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\Console;

use Morozov\PgCompat\Console\MigrationProgress;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;

class MigrationProgressTest extends TestCase
{
    public function testLogHasOnlyFinishedSteps(): void
    {
        $output = new BufferedOutput(OutputInterface::VERBOSITY_NORMAL, false);
        $progress = new MigrationProgress($output);
        $progress->step('Copying 2 tables', 1500, 'rows');
        $progress->item('sales_order');
        $progress->advance(1500);
        $progress->step('Saving');
        $progress->fail();
        self::assertMatchesRegularExpression(
            '/^ ✔ Copying 2 tables  1,500 rows, 0\.\d s\n ✘ Saving  0\.\d s\n$/',
            $output->fetch()
        );
    }

    public function testTerminalShowsTheTableAndTheShare(): void
    {
        $output = new BufferedOutput(OutputInterface::VERBOSITY_NORMAL, true);
        $progress = new MigrationProgress($output);
        $progress->step('Copying 2 tables', 200, 'rows');
        $progress->advance(100);
        $progress->item('sales_order');
        $text = $this->plain($output);
        self::assertStringContainsString('sales_order', $text);
        self::assertStringContainsString(' 50%  100 rows', $text);
    }

    public function testBarDoesNotGoBackAndIsNotFullTooEarly(): void
    {
        $output = new BufferedOutput(OutputInterface::VERBOSITY_NORMAL, true);
        $progress = new MigrationProgress($output);
        $progress->step('Copying', 100, 'rows');
        $progress->advance(300);
        $progress->item('a');
        self::assertStringContainsString(' 99%', $this->plain($output));
        $progress->resize(500);
        $progress->item('b');
        self::assertStringContainsString(' 99%', $this->plain($output));
    }

    public function testDuration(): void
    {
        self::assertSame('2.5 s', MigrationProgress::duration(2.5));
        self::assertSame('1:05', MigrationProgress::duration(65));
        self::assertSame('1:01:05', MigrationProgress::duration(3665));
    }

    private function plain(BufferedOutput $output): string
    {
        return (string) preg_replace('/\e\[[\d;]*[A-Za-z]/', '', $output->fetch());
    }
}
