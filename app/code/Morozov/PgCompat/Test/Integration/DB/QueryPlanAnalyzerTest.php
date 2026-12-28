<?php
declare(strict_types=1);

namespace Morozov\PgCompat\Test\Integration\DB;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Logger\QueryAnalyzerException;
use Magento\Framework\DB\Logger\QueryAnalyzerInterface;
use Magento\TestFramework\Helper\Bootstrap;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;
use PHPUnit\Framework\TestCase;

/**
 * The index check of Magento's query log (dev:query-log:enable --include-index-check=true).
 *
 * @magentoDbIsolation disabled
 * @magentoAppIsolation disabled
 */
class QueryPlanAnalyzerTest extends TestCase
{
    /**
     * @var Postgres
     */
    private Postgres $connection;
    /**
     * @var QueryAnalyzerInterface
     */
    private QueryAnalyzerInterface $analyzer;

    protected function setUp(): void
    {
        $connection = Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection();
        if (!$connection instanceof Postgres) {
            $this->markTestSkipped('Only for Postgres.');
        }
        $this->connection = $connection;
        $this->analyzer = Bootstrap::getObjectManager()->get(QueryAnalyzerInterface::class);
        $this->connection->query('CREATE TABLE pgcompat_plan (id integer PRIMARY KEY, name text)');
        $this->connection->query(
            "INSERT INTO pgcompat_plan SELECT n, 'name ' || n FROM generate_series(1, 5000) AS n"
        );
        $this->connection->getConnection()->exec('ANALYZE pgcompat_plan');
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->query('DROP TABLE IF EXISTS pgcompat_plan');
        }
    }

    public function testFindsAScanWithNamedAndNumberedValues(): void
    {
        $named = $this->analyzer->process('SELECT id FROM pgcompat_plan WHERE name = :name', ['name' => 'name 7']);
        $this->assertStringStartsWith('FULL TABLE SCAN pgcompat_plan (5000 rows)', $named[0]);
        $numbered = $this->analyzer->process('SELECT id FROM pgcompat_plan WHERE name = ?', ['name 7']);
        $this->assertStringContainsString("Filter: (name = 'name 7'::text)", $numbered[0]);
        $this->assertSame([], $this->analyzer->process('SELECT name FROM pgcompat_plan WHERE id = ?', [7]));
    }

    public function testDoesNotRunTheStatementAgain(): void
    {
        $this->analyzer->process('DELETE FROM pgcompat_plan WHERE id = ?', [7]);
        $this->assertSame('5000', (string) $this->connection->fetchOne('SELECT count(*) FROM pgcompat_plan'));
    }

    public function testAStatementWithoutAPlanDoesNotBreakTheTransaction(): void
    {
        $this->connection->beginTransaction();
        try {
            $this->analyzer->process('SELECT id FROM pgcompat_no_such_table', []);
            $this->fail('A plan of a table that does not exist.');
        } catch (QueryAnalyzerException) {
            $this->assertSame('5000', (string) $this->connection->fetchOne('SELECT count(*) FROM pgcompat_plan'));
        } finally {
            $this->connection->rollBack();
        }
    }
}
