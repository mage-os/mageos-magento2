<?php
declare(strict_types=1);

namespace Morozov\PgCompat\Test\Integration\DB;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\TestFramework\Helper\Bootstrap;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;
use Morozov\PgCompat\DB\Connection\ConnectionFactory;
use Morozov\PgCompat\DB\Connection\PlanCache;
use PHPUnit\Framework\TestCase;

/**
 * A connection that PHP keeps between requests must not carry anything over from the previous one.
 *
 * @magentoDbIsolation disabled
 * @magentoAppIsolation disabled
 */
class PersistentConnectionTest extends TestCase
{
    /**
     * @var ConnectionFactory
     */
    private ConnectionFactory $factory;
    /**
     * @var array
     */
    private array $config;

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        if (!$objectManager->get(ResourceConnection::class)->getConnection() instanceof Postgres) {
            $this->markTestSkipped('Only for Postgres.');
        }
        $this->factory = new ConnectionFactory('fpm-fcgi');
        $this->config = $this->factory->normalize(
            ['persistent' => '1'] + $objectManager->get(DeploymentConfig::class)->get('db/connection/default')
        );
        $this->startRequest();
    }

    public function testNextRequestGetsTheSameConnectionWithoutLeftovers(): void
    {
        $first = $this->factory->connect($this->config);
        $process = $this->value($first, 'SELECT pg_backend_pid()');
        $first->exec('CREATE TEMPORARY TABLE pgcompat_left_over (id integer)');
        $first->exec("SET work_mem = '99MB'");
        $first->query('SELECT pg_advisory_lock(770077)');
        $first = null;

        $this->startRequest();
        $second = $this->factory->connect($this->config);
        $this->assertSame($process, $this->value($second, 'SELECT pg_backend_pid()'));
        $this->assertNull($this->value($second, "SELECT to_regclass('pg_temp.pgcompat_left_over')"));
        $this->assertNotSame('99MB', $this->value($second, "SELECT current_setting('work_mem')"));
        $this->assertSame('UTC', $this->value($second, "SELECT current_setting('TimeZone')"));
        $this->assertSame(
            '0',
            $this->value($second, "SELECT count(*) FROM pg_locks WHERE locktype = 'advisory' AND objid = 770077")
        );
    }

    public function testNextRequestKeepsThePlans(): void
    {
        $sql = "SELECT table_name FROM information_schema.tables WHERE table_name = 'eav_attribute'";
        $counts = [];
        foreach ([1, 2] as $request) {
            $this->startRequest();
            $cache = new PlanCache();
            $connection = $this->factory->connect($this->config, $cache);
            $execute = $cache->find($sql, [], $connection);
            $counts[] = str_contains($execute, 'PREPARE');
            $this->assertSame('eav_attribute', $this->value($connection, $execute));
            $cache->succeeded();
            $connection = null;
        }
        $this->assertSame([true, false], $counts);
    }

    /**
     * Postgres accepts the order of SELECT DISTINCT only when it finds the same expression among the columns.
     */
    public function testADistinctSelectOrderedByAnExpressionWithValuesIsPrepared(): void
    {
        $this->startRequest();
        $cache = new PlanCache();
        $connection = $this->factory->connect($this->config, $cache);
        $order = "CASE WHEN table_schema = 'public' AND length(table_name) = 13 THEN 1 ELSE 0 END";
        $execute = $cache->find(
            'SELECT DISTINCT table_name, ' . $order . ' AS first FROM information_schema.tables'
            . " WHERE table_name = 'eav_attribute' AND length(table_name) = 13 ORDER BY " . $order . ' DESC',
            [],
            $connection
        );
        $this->assertStringContainsString('PREPARE', $execute);
        $this->assertSame('eav_attribute', $this->value($connection, $execute));
    }

    /**
     * A list of ids in quotes is one array: numbers for a column of numbers, text with its zeros for a column of text.
     */
    public function testAListOfIdsInQuotesFindsTheSameRowsWithAKeptPlan(): void
    {
        $this->startRequest();
        $cache = new PlanCache();
        $connection = $this->factory->connect($this->config, $cache);
        $rows = "(VALUES (7, '007'), (8, '8'), (9, '09')) AS t (id, code)";
        foreach ([
            "SELECT string_agg(code, ',' ORDER BY id) FROM $rows WHERE id IN ('7', '09')" => '007,09',
            "SELECT string_agg(code, ',' ORDER BY id) FROM $rows WHERE code IN ('7', '09', '8')" => '8,09',
            "SELECT string_agg(code, ',' ORDER BY id) FROM $rows WHERE code NOT IN ('007') AND id NOT IN ('9')" => '8',
        ] as $sql => $expected) {
            $execute = $cache->find($sql, [], $connection);
            $this->assertStringContainsString('PREPARE', $execute);
            $this->assertSame($expected, $this->value($connection, $execute));
            $this->assertSame($expected, $this->value($connection, $sql));
            $cache->succeeded();
        }
    }

    public function testAdaptersOfOneRequestDoNotShareAConnection(): void
    {
        $first = $this->factory->connect($this->config);
        $second = $this->factory->connect($this->config);
        $this->assertNotSame(
            $this->value($first, 'SELECT pg_backend_pid()'),
            $this->value($second, 'SELECT pg_backend_pid()')
        );
    }

    private function startRequest(): void
    {
        (new \ReflectionProperty(ConnectionFactory::class, 'persistentCount'))->setValue(null, 0);
    }

    private function value(\PDO $connection, string $sql): ?string
    {
        $value = $connection->query($sql)->fetchColumn();
        return $value === null ? null : (string) $value;
    }
}
