<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Console;

use Symfony\Component\Console\Formatter\OutputFormatterStyle;
use Symfony\Component\Console\Helper\Helper;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Terminal;

/**
 * Shows from where to where the data goes, beside the elephant of Postgres when the terminal has room for it.
 */
class MigrationHeader
{
    /**
     * Drawn by Charles Clavadetscher, Swiss PostgreSQL Users Group
     *
     * @link https://www.postgresql.org/message-id/5739B36C.50307%40swisspug.org
     */
    private const ELEPHANT = [
        '  ____  ______  ___',
        ' /    )/      \/   \\',
        '(     / __    _\    )',
        ' \    (/ o)  ( o)   )',
        '  \_  (_  )   \ )  _/',
        '    \  /\_/    \)/',
        '     \/ <//|  |\\\\>',
        '          _|  |',
        '          \|_/',
    ];

    private const ELEPHANT_WIDTH = 21;

    private const TEXT_STARTS_AT_LINE = 2;

    private const NAME = '<bg=' . MigrationProgress::POSTGRES . ';fg=black;options=bold> PostGento </>';

    /**
     * @param OutputInterface $output
     */
    public function __construct(private readonly OutputInterface $output)
    {
    }

    /**
     * Show which database is copied to which
     *
     * @param string $source
     * @param string $target
     * @return void
     */
    public function show(string $source, string $target): void
    {
        $source = '<fg=' . MigrationProgress::MYSQL . ">$source</>";
        $target = '<fg=' . MigrationProgress::POSTGRES . ">$target</>";
        $text = [self::NAME, '', $source, '<fg=gray>↓</>', $target];
        $this->output->writeln('');
        if ($this->hasRoomFor($text)) {
            $this->showWithElephant($text);
        } else {
            $this->output->writeln(' ' . self::NAME . "  $source  →  $target");
        }
    }

    /**
     * Check whether the picture fits next to the text
     *
     * @param string[] $text
     * @return bool
     */
    private function hasRoomFor(array $text): bool
    {
        $formatter = $this->output->getFormatter();
        $widths = array_map(static fn ($line) => Helper::width(Helper::removeDecoration($formatter, $line)), $text);
        return $this->output->isDecorated()
            && (new Terminal())->getWidth() > self::ELEPHANT_WIDTH + max($widths) + 5;
    }

    /**
     * Show the text next to the picture
     *
     * @param string[] $text
     * @return void
     */
    private function showWithElephant(array $text): void
    {
        $colour = new OutputFormatterStyle(MigrationProgress::POSTGRES);
        foreach (self::ELEPHANT as $number => $line) {
            $beside = $text[$number - self::TEXT_STARTS_AT_LINE] ?? '';
            // The formatter would take "\>" and "</" in the drawing for its own marks.
            $this->output->writeln(
                ' ' . $colour->apply(str_pad($line, self::ELEPHANT_WIDTH))
                . '    ' . $this->output->getFormatter()->format($beside),
                OutputInterface::OUTPUT_RAW
            );
        }
    }
}
