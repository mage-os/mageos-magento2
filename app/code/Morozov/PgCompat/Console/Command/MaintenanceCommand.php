<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line

namespace Morozov\PgCompat\Console\Command;

use Magento\Framework\App\MaintenanceMode;
use Morozov\PgCompat\DB\Maintenance;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * bin/magento postgento:maintenance
 */
class MaintenanceCommand extends Command
{
    /**
     * @param Maintenance $maintenance
     * @param MaintenanceMode $maintenanceMode
     */
    public function __construct(
        private readonly Maintenance $maintenance,
        private readonly MaintenanceMode $maintenanceMode
    ) {
        parent::__construct();
    }

    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this->setName('postgento:maintenance')
            ->setDescription('Makes the Postgres database smaller and faster')
            ->addArgument('task', InputArgument::OPTIONAL, 'all, analyze, vacuum or reindex', Maintenance::ALL)
            ->addOption('yes', 'y', InputOption::VALUE_NONE, 'Do not ask for confirmation')
            ->setHelp(<<<'HELP'
                <info>all</info>      Writes every table and index anew. CLOSES THE STORE: it is put into maintenance mode
                         and opened again at the end. Needs free disk space for a copy of the largest table.

                The store stays open during these:
                <info>analyze</info>  Collects the statistics that Postgres needs to choose fast plans
                <info>vacuum</info>   The same, and makes the space of deleted rows usable again (runs every night by cron)
                <info>reindex</info>  Builds all indexes anew, which makes them smaller
                HELP);
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $task = (string) $input->getArgument('task');
        if (!$this->maintenance->isPostgres()) {
            $io->error('This store does not use Postgres.');
            return Command::FAILURE;
        }
        $close = $this->maintenance->stopsStore($task) && !$this->maintenanceMode->isOn();
        if ($close && !$input->getOption('yes')
            && !$io->confirm('The store will be closed until this is done. Continue?', false)
        ) {
            return Command::FAILURE;
        }

        $before = $this->maintenance->size();
        $start = microtime(true);
        try {
            if ($close) {
                $this->maintenanceMode->set(true);
                $io->writeln('The store is closed. If you interrupt this, open it with maintenance:disable.');
            }
            $this->maintenance->run($task);
        } catch (\InvalidArgumentException | \PDOException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        } finally {
            if ($close) {
                $this->maintenanceMode->set(false);
                $io->writeln('The store is open again.');
            }
        }
        $io->success(sprintf(
            'Done in %d seconds. The database takes %d MB, before it was %d MB.',
            ceil(microtime(true) - $start),
            $this->maintenance->size() >> 20,
            $before >> 20
        ));
        return Command::SUCCESS;
    }
}
