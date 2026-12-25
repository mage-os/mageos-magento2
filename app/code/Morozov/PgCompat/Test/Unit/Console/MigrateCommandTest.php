<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\Console;

use Magento\Framework\Indexer\ConfigInterface;
use Morozov\PgCompat\Console\Command\MigrateCommand;
use Morozov\PgCompat\Migration\Migrator;
use Morozov\PgCompat\Migration\MysqlSource;
use Morozov\PgCompat\Migration\OldStore;
use Morozov\PgCompat\Migration\PostgresTarget;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class MigrateCommandTest extends TestCase
{
    /**
     * With both, the database of env.php was copied and --dbname was left unused without a word.
     */
    public function testAFolderAndADatabaseNameAreNotTakenTogether(): void
    {
        $oldStore = $this->createMock(OldStore::class);
        $oldStore->expects($this->never())->method('read');
        $source = $this->createMock(MysqlSource::class);
        $source->expects($this->never())->method('connect');
        $migrator = $this->createMock(Migrator::class);
        $migrator->expects($this->never())->method('run');
        $target = $this->createMock(PostgresTarget::class);
        $target->method('isPostgres')->willReturn(true);
        $command = new MigrateCommand(
            $oldStore,
            $source,
            $target,
            $migrator,
            $this->createMock(ConfigInterface::class)
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Give --from, or --dbname and --user, not both');
        (new CommandTester($command))->execute(['--from' => '/old/store', '--dbname' => 'other', '--yes' => true]);
    }
}
