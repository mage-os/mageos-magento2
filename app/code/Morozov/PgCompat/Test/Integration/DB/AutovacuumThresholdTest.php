<?php
declare(strict_types=1);

namespace Morozov\PgCompat\Test\Integration\DB;

use Magento\Framework\App\ResourceConnection;
use Magento\TestFramework\Helper\Bootstrap;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;
use Morozov\PgCompat\DB\Dialect\AutovacuumThreshold;
use PHPUnit\Framework\TestCase;

/**
 * @magentoDbIsolation disabled
 * @magentoAppIsolation disabled
 */
class AutovacuumThresholdTest extends TestCase
{
    private const TABLES = ['pgcompat_vacuum_plain', 'pgcompat_vacuum_own', 'pgcompat_vacuum_unlogged'];

    /**
     * @var Postgres
     */
    private Postgres $connection;

    protected function setUp(): void
    {
        $connection = Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection();
        if (!$connection instanceof Postgres) {
            $this->markTestSkipped('MySQL removes old versions of rows by itself.');
        }
        $this->connection = $connection;
        $this->dropTables();
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->dropTables();
        }
    }

    public function testATableIsCleanedAt2PercentUnlessItHasItsOwnSetting(): void
    {
        $this->pdo()->exec(
            'CREATE TABLE pgcompat_vacuum_plain (id int PRIMARY KEY, value text) WITH (fillfactor = 90);'
            . ' CREATE TABLE pgcompat_vacuum_own (id int PRIMARY KEY) WITH (autovacuum_vacuum_scale_factor = 0.5);'
            . ' CREATE UNLOGGED TABLE pgcompat_vacuum_unlogged (id int PRIMARY KEY)'
        );
        $threshold = new AutovacuumThreshold();
        $threshold->lower($this->pdo());

        $this->assertSame(
            [
                'pgcompat_vacuum_own' => '{autovacuum_vacuum_scale_factor=0.5}',
                'pgcompat_vacuum_plain' => '{fillfactor=90,autovacuum_vacuum_scale_factor=0.02,'
                    . 'autovacuum_vacuum_insert_scale_factor=0.02,autovacuum_analyze_scale_factor=0.05}',
                'pgcompat_vacuum_unlogged' => null,
            ],
            $this->settings()
        );
        $this->assertSame(0, $threshold->lower($this->pdo()), 'Nothing is left to do the second time.');
    }

    public function testTheTablesOfMagentoHaveTheSettingAndCanBeWrittenTo(): void
    {
        (new AutovacuumThreshold())->lower($this->pdo());

        $settings = (string) $this->pdo()
            ->query("SELECT reloptions::text FROM pg_class WHERE oid = 'catalog_product_entity_int'::regclass")
            ->fetchColumn();
        $this->assertStringContainsString('autovacuum_vacuum_scale_factor=0.02', $settings);
        $this->connection->insertOnDuplicate('core_config_data', ['path' => 'pgcompat/vacuum/test', 'value' => '1']);
        $this->assertSame(
            1,
            $this->connection->delete('core_config_data', ['path = ?' => 'pgcompat/vacuum/test'])
        );
    }

    private function settings(): array
    {
        return $this->pdo()->query(
            "SELECT relname, reloptions::text FROM pg_class WHERE relname LIKE 'pgcompat_vacuum_%' AND relkind = 'r'"
            . ' ORDER BY relname'
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    private function dropTables(): void
    {
        $this->pdo()->exec('DROP TABLE IF EXISTS ' . implode(', ', self::TABLES));
    }

    private function pdo(): \PDO
    {
        return $this->connection->getConnection();
    }
}
