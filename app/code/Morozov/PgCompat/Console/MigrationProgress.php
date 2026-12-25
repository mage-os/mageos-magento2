<?php

declare(strict_types=1);

// phpcs:disable Magento2.Functions.StaticFunction -- functions without state

namespace Morozov\PgCompat\Console;

use Morozov\PgCompat\Migration\Progress;
use Symfony\Component\Console\Helper\Helper;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Terminal;

/**
 * Finished steps stay on the screen as a list, the current one moves below them.
 *
 * In a file, a pipe or the log of a build server there is nothing to move, so only the finished steps are written.
 */
class MigrationProgress implements Progress
{
    public const MYSQL = '#f29111';

    public const POSTGRES = '#4f9bd9';

    private const FRAMES = ['⠋', '⠙', '⠹', '⠸', '⠼', '⠴', '⠦', '⠧', '⠇', '⠏'];

    private const REDRAW_SECONDS = 0.08;

    /** The speed of the first moments says little about the time that is left */
    private const SECONDS_BEFORE_FORECAST = 3;

    /**
     * @var ProgressBar|null
     */
    private ?ProgressBar $bar = null;

    /**
     * @var string
     */
    private string $title = '';

    /**
     * @var string
     */
    private string $unit = '';

    /**
     * @var string
     */
    private string $item = '';

    /**
     * @var int
     */
    private int $total = 0;

    /**
     * @var int
     */
    private int $done = 0;

    /**
     * @var float
     */
    private float $share = 0.0;

    /**
     * @var float
     */
    private float $start = 0.0;

    /**
     * @var float
     */
    private float $drawn = 0.0;

    /**
     * @param OutputInterface $output
     */
    public function __construct(private readonly OutputInterface $output)
    {
    }

    /**
     * @inheritdoc
     */
    public function step(string $title, int $units = 0, string $unit = ''): void
    {
        $this->finish();
        $this->title = $title;
        $this->unit = $unit;
        $this->item = '';
        $this->total = $units;
        $this->done = 0;
        $this->share = 0.0;
        $this->start = microtime(true);
        if ($this->output->isDecorated()) {
            $this->bar = $this->createBar($units > 0);
            $this->draw();
        }
    }

    /**
     * @inheritdoc
     */
    public function item(string $name): void
    {
        $this->item = $name;
        if ($this->output->isVerbose()) {
            $this->bar?->clear();
            $this->output->writeln("   <fg=gray>$name</>");
        }
        // The database may be busy with it for a while, so it is shown at once.
        $this->draw();
    }

    /**
     * @inheritdoc
     */
    public function advance(int $units): void
    {
        $this->done += $units;
        if (microtime(true) - $this->drawn >= self::REDRAW_SECONDS) {
            $this->draw();
        }
    }

    /**
     * @inheritdoc
     */
    public function resize(int $difference): void
    {
        $this->total = max(0, $this->total + $difference);
    }

    /**
     * The current step has succeeded.
     *
     * @return void
     */
    public function finish(): void
    {
        $this->close('<fg=green>✔</>');
    }

    /**
     * The current step has failed.
     *
     * @return void
     */
    public function fail(): void
    {
        $this->close('<fg=red>✘</>');
    }

    /**
     * Format a duration
     *
     * @param float $seconds
     * @return string
     */
    public static function duration(float $seconds): string
    {
        if ($seconds < 10) {
            return sprintf('%.1f s', $seconds);
        }
        $seconds = (int) round($seconds);
        return $seconds < 3600
            ? sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60)
            : sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60);
    }

    /**
     * Finish the current step
     *
     * @param string $mark
     * @return void
     */
    private function close(string $mark): void
    {
        if ($this->title === '') {
            return;
        }
        $this->bar?->clear();
        $this->bar = null;
        $amount = $this->done > 0 ? number_format($this->done) . ' ' . $this->unit . ', ' : '';
        $this->output->writeln(sprintf(
            ' %s %s  <fg=gray>%s%s</>',
            $mark,
            $this->title,
            $amount,
            self::duration(microtime(true) - $this->start)
        ));
        $this->title = '';
    }

    /**
     * Create the progress bar of a step
     *
     * @param bool $isMeasured
     * @return ProgressBar
     */
    private function createBar(bool $isMeasured): ProgressBar
    {
        $bar = new ProgressBar($this->output);
        $bar->setPlaceholderFormatter('spinner', static fn () => self::FRAMES[(int) (microtime(true) * 12) % 10]);
        $bar->setPlaceholderFormatter('title', fn () => $this->title);
        $bar->setPlaceholderFormatter('bar', fn () => $this->bar());
        $bar->setPlaceholderFormatter('numbers', fn () => $this->numbers());
        $bar->setPlaceholderFormatter('item', fn () => Helper::substr($this->item, 0, $this->width() - 4));
        $bar->setFormat(
            ' <fg=' . self::POSTGRES . ">%spinner%</> <options=bold>%title%</>\n"
            . ($isMeasured ? "   %bar%  %numbers%\n" : '')
            . '   <fg=gray>%item%</>'
        );
        return $bar;
    }

    /**
     * Draw the current state
     *
     * @return void
     */
    private function draw(): void
    {
        $this->drawn = microtime(true);
        $this->bar?->display();
    }

    /**
     * Goes over from the colour of MySQL to the one of Postgres.
     *
     * @return string
     */
    private function bar(): string
    {
        $width = max(10, min(40, $this->width() - 56));
        $filled = (int) floor($this->share() * $width);
        $bar = '';
        for ($i = 0; $i < $filled; $i++) {
            $bar .= sprintf('<fg=%s>━</>', self::blend($i / max(1, $width - 1)));
        }
        return $bar . '<fg=gray>' . str_repeat('─', $width - $filled) . '</>';
    }

    /**
     * Format the share, the time and the amount
     *
     * @return string
     */
    private function numbers(): string
    {
        $share = $this->share();
        $text = sprintf('<options=bold>%3d%%</>', floor($share * 100));
        $seconds = microtime(true) - $this->start;
        $text .= sprintf('  <fg=gray>%s %s', number_format($this->done), $this->unit);
        if ($seconds >= self::SECONDS_BEFORE_FORECAST && $share > 0) {
            $text .= sprintf(
                ' · %s/s · %s left',
                number_format($this->done / $seconds),
                self::duration($seconds / $share - $seconds)
            );
        }
        return $text . '</>';
    }

    /**
     * Get the finished share of the step
     *
     * MySQL only estimates the number of rows, so the total changes on the way. The bar never goes back, and it is full
     * only when the step is over.
     *
     * @return float
     */
    private function share(): float
    {
        $share = $this->total > 0 ? $this->done / $this->total : 0;
        return $this->share = max($this->share, min(0.99, $share));
    }

    /**
     * Get the width of the terminal
     *
     * @return int
     */
    private function width(): int
    {
        return (new Terminal())->getWidth();
    }

    /**
     * Mix the colours of both databases
     *
     * @param float $share
     * @return string
     */
    private static function blend(float $share): string
    {
        $colour = '#';
        foreach ([1, 3, 5] as $offset) {
            $from = hexdec(substr(self::MYSQL, $offset, 2));
            $to = hexdec(substr(self::POSTGRES, $offset, 2));
            $colour .= sprintf('%02x', (int) round($from + ($to - $from) * $share));
        }
        return $colour;
    }
}
