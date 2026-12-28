<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line

namespace Morozov\PgCompat\Console\Command;

use Magento\Framework\Indexer\ConfigInterface;
use Morozov\PgCompat\Console\MigrationHeader;
use Morozov\PgCompat\Console\MigrationProgress;
use Morozov\PgCompat\Migration\Migrator;
use Morozov\PgCompat\Migration\MysqlSource;
use Morozov\PgCompat\Migration\OldStore;
use Morozov\PgCompat\Migration\Plan;
use Morozov\PgCompat\Migration\PostgresTarget;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * bin/magento postgento:migrate
 */
class MigrateCommand extends Command
{
    private const PASSWORD_VARIABLE = 'MYSQL_PWD';

    /**
     * @param OldStore $oldStore
     * @param MysqlSource $source
     * @param PostgresTarget $target
     * @param Migrator $migrator
     * @param ConfigInterface $indexerConfig
     */
    public function __construct(
        private readonly OldStore $oldStore,
        private readonly MysqlSource $source,
        private readonly PostgresTarget $target,
        private readonly Migrator $migrator,
        private readonly ConfigInterface $indexerConfig
    ) {
        parent::__construct();
    }

    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this->setName('postgento:migrate')
            ->setDescription('Copies the data of a MySQL store to this store on Postgres')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only check both stores and show what will be done')
            ->addOption('from', null, InputOption::VALUE_REQUIRED, 'Folder of the old Magento; its env.php is used')
            ->addOption('host', null, InputOption::VALUE_REQUIRED, 'MySQL host, when there is no folder', 'localhost')
            ->addOption('dbname', null, InputOption::VALUE_REQUIRED, 'MySQL database')
            ->addOption('user', null, InputOption::VALUE_REQUIRED, 'MySQL user')
            ->addOption('prefix', null, InputOption::VALUE_REQUIRED, 'Table prefix of the old store', '')
            ->addOption('skip', null, InputOption::VALUE_REQUIRED, 'Tables to leave out, for example "report_*,wishlist"')
            ->addOption('yes', 'y', InputOption::VALUE_NONE, 'Do not ask for confirmation')
            ->setHelp('The MySQL password is taken from env.php, from ' . self::PASSWORD_VARIABLE . ' or asked for.');
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!$this->target->isPostgres()) {
            $io->error('This store does not use Postgres. Run the command in the new store.');
            return Command::FAILURE;
        }
        $problems = $this->connect($input, $io);
        (new MigrationHeader($io))->show($this->source->title(), $this->target->title());
        if (!$input->getOption('from')) {
            $io->note('Without --from the maintenance mode and the encryption key of the old store cannot be checked.');
        }
        $skip = array_filter(array_map('trim', explode(',', (string) $input->getOption('skip'))));
        $plan = $this->migrator->plan($skip);
        $this->show($plan, $io);

        $isUsed = $this->target->hasRows('sales_order') || $this->target->hasRows('customer_entity');
        if ($isUsed) {
            $io->warning('The new store already has orders or customers. They will be deleted.');
        }
        foreach ($problems as $problem) {
            $io->warning($problem);
        }
        if ($input->getOption('dry-run')) {
            $io->writeln($problems ? 'Nothing was changed. Solve the problems above first.' : 'Nothing was changed.');
            return $problems ? Command::FAILURE : Command::SUCCESS;
        }
        if ($problems) {
            return Command::FAILURE;
        }
        $io->caution('The old store must be in maintenance mode, with cron stopped, until this one replaces it.'
            . ' An order placed there during or after the copy will not get here.');
        $question = 'Replace all data in the Postgres database "' . $this->target->database() . '"?';
        if (!$input->getOption('yes') && !$io->confirm($question, false)) {
            return Command::FAILURE;
        }
        return $this->migrate($plan, $io);
    }

    /**
     * Connect to the old store and describe where it is
     *
     * @param InputInterface $input
     * @param SymfonyStyle $io
     * @return string[] Problems that stop the migration
     */
    private function connect(InputInterface $input, SymfonyStyle $io): array
    {
        if ($input->getOption('from')) {
            if ($input->getOption('dbname') || $input->getOption('user')) {
                // Otherwise the database of env.php would be copied, not the one that was asked for.
                throw new \InvalidArgumentException(
                    'Give --from, or --dbname and --user, not both: with --from the database is taken from env.php'
                    . ' of the old store.'
                );
            }
            $old = $this->oldStore->read($input->getOption('from'));
            $this->source->connect($old['connection'], $old['prefix']);
            return $old['problems'];
        }
        if (!$input->getOption('dbname') || !$input->getOption('user')) {
            throw new \InvalidArgumentException('Give the folder of the old store in --from, or --dbname and --user.');
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction -- as an option others could see the password
        $password = getenv(self::PASSWORD_VARIABLE);
        $this->source->connect([
            'host' => $input->getOption('host'),
            'dbname' => $input->getOption('dbname'),
            'username' => $input->getOption('user'),
            'password' => $password === false ? (string) $io->askHidden('MySQL password') : $password,
        ], $input->getOption('prefix'));
        return [];
    }

    /**
     * Show what will be copied
     *
     * @param Plan $plan
     * @param SymfonyStyle $io
     * @return void
     */
    private function show(Plan $plan, SymfonyStyle $io): void
    {
        $io->section(count($plan->copy) . ' tables to copy');
        $rows = [];
        foreach ($plan->copy as $table => ['core' => $isCore, 'create' => $create, 'add' => $columns]) {
            if ($create || $columns || !$isCore) {
                $rows[] = [
                    $table,
                    $isCore ? 'Magento' : 'other module',
                    $create ? 'will be created' : ($columns ? 'new columns: ' . implode(', ', $columns) : 'exists'),
                ];
            }
        }
        $io->writeln($rows ? 'All exist in both stores except:' : 'All of them exist in both stores.');
        if ($rows) {
            $io->table(['Table', 'Belongs to', 'In the new store'], $rows);
        }
        $io->section(count($plan->skip) . ' tables to leave out');
        foreach (array_count_values($plan->skip) as $reason => $count) {
            $io->writeln(" $count: $reason");
        }
        if ($io->isVerbose()) {
            foreach ($plan->skip as $table => $reason) {
                $io->writeln(" $table: $reason");
            }
        }
        if ($plan->notices) {
            $io->section('The stores differ. The old one is probably of another version');
            $io->listing($plan->notices);
        }
    }

    /**
     * Get the indexers that the old store updates on schedule
     *
     * @return string[]
     */
    private function indexersOnSchedule(): array
    {
        $views = $this->source->scheduledViews();
        $indexers = array_filter(
            $this->indexerConfig->getIndexers(),
            static fn (array $indexer) => in_array($indexer['view_id'], $views, true)
        );
        return array_column($indexers, 'indexer_id');
    }

    /**
     * Copy the store and report the result
     *
     * @param Plan $plan
     * @param SymfonyStyle $io
     * @return int
     */
    private function migrate(Plan $plan, SymfonyStyle $io): int
    {
        $scheduled = $this->indexersOnSchedule();
        $start = microtime(true);
        $progress = new MigrationProgress($io);
        $io->newLine();
        try {
            $result = $this->migrator->run($plan, $progress);
            $progress->finish();
        } catch (\Throwable $e) {
            $progress->fail();
            $io->error([$e->getMessage(), 'The Postgres database was left as it was.']);
            return Command::FAILURE;
        }
        if ($result['warnings']) {
            $io->section('To check');
            $io->listing($result['warnings']);
        }
        $io->writeln(['', sprintf(
            ' <bg=green;fg=black;options=bold> DONE </>  %s rows of %d tables were copied and compared in %s',
            number_format($result['rows']),
            $result['tables'],
            MigrationProgress::duration(microtime(true) - $start)
        ), '', ' Now run:', '']);
        $commands = array_filter([
            'bin/magento setup:upgrade',
            $scheduled ? 'bin/magento indexer:set-mode schedule ' . implode(' ', $scheduled) : null,
            'bin/magento indexer:reindex',
            'bin/magento cache:flush',
        ]);
        foreach ($commands as $command) {
            $io->writeln('   <fg=' . MigrationProgress::POSTGRES . ">$command</>");
        }
        $io->newLine();
        $io->writeln(' Copy pub/media from the old store too. The address and index prefix of the search engine stay as in'
            . ' the new store; all other settings, also the addresses of the site, are from the old one.');
        return Command::SUCCESS;
    }
}
