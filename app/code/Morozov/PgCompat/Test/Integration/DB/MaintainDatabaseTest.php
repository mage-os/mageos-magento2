<?php
declare(strict_types=1);

namespace Morozov\PgCompat\Test\Integration\DB;

use Magento\Cron\Model\ConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\TestFramework\Helper\Bootstrap;
use Morozov\PgCompat\Cron\MaintainDatabase;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;
use Morozov\PgCompat\DB\Maintenance;
use PHPUnit\Framework\TestCase;

/**
 * @magentoDbIsolation disabled
 * @magentoAppIsolation disabled
 */
class MaintainDatabaseTest extends TestCase
{
    public function testTheNightlyJobCollectsStatisticsOfASmallTable(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $job = $objectManager->get(ConfigInterface::class)->getJobs()['default']['postgento_maintain_database'];
        $this->assertSame(MaintainDatabase::class, $job['instance']);

        $connection = $objectManager->get(ResourceConnection::class)->getConnection();
        if (!$connection instanceof Postgres) {
            $objectManager->get($job['instance'])->{$job['method']}();
            $this->markTestSkipped('Nothing to do on MySQL.');
        }
        $connection->query('CREATE TABLE pgcompat_small (id integer)');
        try {
            $connection->query('INSERT INTO pgcompat_small VALUES (1), (2)');
            $rows = "SELECT reltuples::integer FROM pg_class WHERE relname = 'pgcompat_small'";
            $this->assertSame('-1', (string) $connection->fetchOne($rows));
            $objectManager->get($job['instance'])->{$job['method']}();
            $this->assertSame('2', (string) $connection->fetchOne($rows));
        } finally {
            $connection->query('DROP TABLE pgcompat_small');
        }
    }

    public function testEveryTaskRuns(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $maintenance = $objectManager->get(Maintenance::class);
        if (!$maintenance->isPostgres()) {
            $this->markTestSkipped('Only for Postgres.');
        }
        $connection = $objectManager->get(ResourceConnection::class)->getConnection();
        $file = "SELECT pg_relation_filenode('store')";
        $first = $connection->fetchOne($file);
        foreach ([Maintenance::ANALYZE, Maintenance::VACUUM, Maintenance::REINDEX] as $task) {
            $maintenance->run($task);
        }
        $this->assertSame($first, $connection->fetchOne($file));
        $maintenance->run(Maintenance::ALL);
        $this->assertNotSame($first, $connection->fetchOne($file), 'The table was not written anew.');
        $this->assertSame('0', (string) $connection->fetchOne("SELECT current_setting('lock_timeout')"));
    }
}
