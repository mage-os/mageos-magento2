<?php
declare(strict_types=1);

namespace Morozov\PgCompat\Test\Integration\DB;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Ddl\Table;
use Magento\TestFramework\Helper\Bootstrap;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;
use PHPUnit\Framework\TestCase;

/**
 * A table that Magento makes while the store runs must not wait for setup:upgrade.
 *
 * @magentoDbIsolation disabled
 * @magentoAppIsolation disabled
 */
class TableTuningTest extends TestCase
{
    private const TABLE = 'pgcompat_tuning_grid';
    private const COPY = 'pgcompat_tuning_grid_copy';

    /**
     * @var Postgres
     */
    private Postgres $connection;

    protected function setUp(): void
    {
        $connection = Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection();
        if (!$connection instanceof Postgres) {
            $this->markTestSkipped('MySQL keeps empty values first and removes old versions of rows by itself.');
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

    public function testATableMadeByTheAdapterIsReadyAtOnce(): void
    {
        $this->connection->createTable($this->grid());

        $this->assertReady(self::TABLE);
    }

    /**
     * The indexer of the customer grid drops its table and makes it anew.
     */
    public function testATableThatIsDroppedAndMadeAnewIsReadyAgain(): void
    {
        $this->connection->createTable($this->grid());
        $this->connection->dropTable(self::TABLE);
        $this->connection->createTable($this->grid());

        $this->assertReady(self::TABLE);
    }

    /**
     * The indexer of catalog rules fills a copy of its table and swaps the two.
     */
    public function testACopyOfATableIsReadyAtOnce(): void
    {
        $this->connection->createTable($this->grid());
        $this->connection->createTableLike(self::COPY, self::TABLE);

        $this->assertReady(self::COPY);
    }

    public function testTheFirstPageOfASortedListIsReadFromTheIndex(): void
    {
        $this->connection->createTable($this->grid());
        $this->pdo()->exec(
            'INSERT INTO ' . self::TABLE . ' (entity_id, name, created_at)'
            . " SELECT n, 'Name ' || n,"
            . " CASE WHEN n % 50 = 0 THEN NULL ELSE timestamp '2026-01-01' + n * interval '1 minute' END"
            . ' FROM generate_series(1, 20000) AS n; ANALYZE ' . self::TABLE
        );
        $select = $this->connection->select()->from(self::TABLE)->order('created_at DESC')->limit(20);

        // As it is sent: with the primary key after the date, which decides between rows of the same date.
        $plan = implode(
            "\n",
            $this->pdo()->query('EXPLAIN ' . $select->assembleForResult())->fetchAll(\PDO::FETCH_COLUMN)
        );
        $this->assertStringContainsString('Index Scan Backward', $plan);
        $this->assertStringNotContainsString('Seq Scan', $plan);
        $this->assertStringNotContainsString('Sort', $plan, 'Rows of the same date are not sorted by the key.');
        $this->assertSame(
            '19999',
            (string) $this->connection->fetchOne($select),
            'The newest row comes first and rows without a date last, as in MySQL.'
        );
    }

    private function assertReady(string $table): void
    {
        // The name of the first table ends as the name of a list table does, see etc/di.xml; that of its copy not.
        $this->assertSame(
            $table === self::TABLE
                ? ['(created_at NULLS FIRST, entity_id)', '(entity_id)', '(group_id NULLS FIRST, entity_id)',
                    '(name NULLS FIRST, entity_id)']
                : ['(created_at NULLS FIRST)', '(entity_id)', '(group_id)', '(name NULLS FIRST)'],
            $this->indexes($table)
        );
        $this->assertStringContainsString(
            'autovacuum_vacuum_scale_factor=0.02',
            (string) $this->pdo()->query("SELECT reloptions::text FROM pg_class WHERE oid = '$table'::regclass")
                ->fetchColumn()
        );
    }

    private function grid(): Table
    {
        return $this->connection->newTable(self::TABLE)
            ->addColumn('entity_id', Table::TYPE_INTEGER, null, ['nullable' => false, 'primary' => true])
            ->addColumn('name', Table::TYPE_TEXT, 255, ['nullable' => true])
            ->addColumn('group_id', Table::TYPE_INTEGER, null, ['nullable' => true])
            ->addColumn('created_at', Table::TYPE_TIMESTAMP, null, ['nullable' => true])
            ->addIndex(strtoupper(self::TABLE) . '_NAME', ['name'])
            ->addIndex(strtoupper(self::TABLE) . '_GROUP_ID', ['group_id'])
            ->addIndex(strtoupper(self::TABLE) . '_CREATED_AT', ['created_at']);
    }

    /**
     * @return string[] Columns of each index of the table
     */
    private function indexes(string $table): array
    {
        return $this->pdo()->query(
            "SELECT substring(indexdef FROM '\\(.*\\)$') FROM pg_indexes WHERE tablename = '$table' ORDER BY 1"
        )->fetchAll(\PDO::FETCH_COLUMN);
    }

    private function dropTables(): void
    {
        $this->pdo()->exec('DROP TABLE IF EXISTS ' . self::COPY . ', ' . self::TABLE);
    }

    private function pdo(): \PDO
    {
        return $this->connection->getConnection();
    }
}
