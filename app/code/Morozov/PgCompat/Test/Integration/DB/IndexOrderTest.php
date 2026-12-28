<?php
declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Integration\DB;

use Magento\Framework\App\ResourceConnection;
use Magento\Sales\Model\ResourceModel\Order\Grid\Collection as OrderGrid;
use Magento\TestFramework\Helper\Bootstrap;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;
use Morozov\PgCompat\DB\Dialect\IndexOrder;
use Morozov\PgCompat\DB\Setup\DbSchemaReader;
use PHPUnit\Framework\TestCase;

/**
 * First what the database does with such an index, then the one place of Magento that needs it: a sorted grid.
 *
 * @magentoDbIsolation disabled
 * @magentoAppIsolation disabled
 */
class IndexOrderTest extends TestCase
{
    private const TABLE = 'pgcompat_index_order_test';

    /** A list table by the end of its name, see etc/di.xml */
    private const LIST_TABLE = 'pgcompat_index_order_test_grid';

    /**
     * @var Postgres
     */
    private Postgres $connection;

    protected function setUp(): void
    {
        $connection = Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection();
        if (!$connection instanceof Postgres) {
            $this->markTestSkipped('MySQL keeps empty values first in every index.');
        }
        $this->connection = $connection;
        $this->pdo()->exec('DROP TABLE IF EXISTS ' . self::TABLE . ', ' . self::LIST_TABLE);
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->pdo()->exec('DROP TABLE IF EXISTS ' . self::TABLE . ', ' . self::LIST_TABLE);
        }
    }

    public function testOnlyColumnsThatCanBeEmptyAndAreNotWholeNumbersAreChanged(): void
    {
        $this->createTable();
        $order = $this->indexOrder();
        $order->align($this->pdo());

        $this->assertSame(
            [
                't_code_created' => '(code, created_at NULLS FIRST)',
                't_created' => '(created_at NULLS FIRST)',
                't_customer' => '(customer_id)',
                't_name_code' => '(name NULLS FIRST, code)',
                't_name_key' => '(name NULLS FIRST)',
                't_pkey' => '(id)',
                't_position' => '(sort_position DESC)',
            ],
            $this->indexes()
        );
        $this->assertSame(0, $order->align($this->pdo()), 'Nothing is left to do the second time.');
        $this->assertStringContainsString(
            'UNIQUE',
            (string) $this->pdo()->query("SELECT pg_get_indexdef('t_name_code'::regclass)")->fetchColumn()
        );
    }

    public function testAColumnThatMayNoLongerBeEmptyGetsItsIndexBack(): void
    {
        $this->createTable();
        $order = $this->indexOrder();
        $order->align($this->pdo());
        $this->pdo()->exec('ALTER TABLE ' . self::TABLE . ' ALTER COLUMN created_at SET NOT NULL');

        $this->assertSame(2, $order->align($this->pdo()));
        $this->assertSame('(created_at)', $this->indexes()['t_created']);
    }

    public function testRowsSortedTheWayMysqlDoesAreReadFromTheIndex(): void
    {
        $this->createTable();
        $this->pdo()->exec(
            'INSERT INTO ' . self::TABLE . " (name, code, customer_id, created_at) SELECT 'n' || i, 'c' || i, i,"
            . " CASE WHEN i % 50 = 0 THEN NULL ELSE now() - i * interval '1 minute' END FROM generate_series(1, 5000) i"
        );
        $sorted = 'SELECT id FROM ' . self::TABLE . ' ORDER BY created_at DESC NULLS LAST LIMIT 5';
        $before = $this->pdo()->query($sorted)->fetchAll(\PDO::FETCH_COLUMN);
        $this->pdo()->exec('ANALYZE ' . self::TABLE);
        $this->assertStringNotContainsString('t_created', $this->plan($sorted));

        $this->indexOrder()->align($this->pdo());
        $this->pdo()->exec('ANALYZE ' . self::TABLE);

        $this->assertStringContainsString('Index Scan Backward using t_created', $this->plan($sorted));
        $this->assertSame($before, $this->pdo()->query($sorted)->fetchAll(\PDO::FETCH_COLUMN));
        $this->assertStringContainsString(
            'Index Scan using t_created',
            $this->plan('SELECT id FROM ' . self::TABLE . ' ORDER BY created_at ASC NULLS FIRST LIMIT 5')
        );
    }

    /**
     * A unique key is a constraint, whose index Postgres always keeps in its own order, so it becomes a unique index.
     */
    public function testAUniqueKeyStaysUniqueAndGivesRowsInTheOrderOfMysql(): void
    {
        $this->createTable();
        $this->indexOrder()->align($this->pdo());
        $table = self::TABLE;
        $this->pdo()->exec(
            "INSERT INTO $table (name, code) SELECT CASE WHEN i % 50 = 0 THEN NULL ELSE 'n' || i END, 'c' || i"
            . ' FROM generate_series(1, 5000) i'
        );
        $this->pdo()->exec("ANALYZE $table");

        // The key of the table is what the adapter adds after the order of a select.
        $plan = $this->plan("SELECT id FROM $table ORDER BY name ASC NULLS FIRST, id ASC LIMIT 5");
        $this->assertStringContainsString('Index Scan using t_name_key', $plan);
        $this->assertStringNotContainsString('Seq Scan', $plan);

        $this->pdo()->exec("INSERT INTO $table (name, code) VALUES ('n1', 'new') ON CONFLICT (name) DO UPDATE SET code = 'same'");
        $this->assertSame('same', $this->pdo()->query("SELECT code FROM $table WHERE name = 'n1'")->fetchColumn());
        try {
            $this->pdo()->exec("INSERT INTO $table (name, code) VALUES ('n1', 'again')");
            $this->fail('The same name was saved twice.');
        } catch (\PDOException $e) {
            $this->assertSame('23505', $e->getCode());
        }
    }

    public function testMagentoStillSeesAndDropsTheUniqueKey(): void
    {
        $this->createTable();
        $this->indexOrder()->align($this->pdo());
        $this->connection->resetDdlCache(self::TABLE);

        $keys = array_column($this->connection->getIndexList(self::TABLE), null, 'RELATION_NAME');
        $this->assertSame('unique', $keys['t_name_key']['INDEX_TYPE']);
        $this->assertSame(['name'], $keys['t_name_key']['COLUMNS_LIST']);

        $this->connection->dropIndex(self::TABLE, $keys['t_name_key']['KEY_NAME']);
        $this->assertArrayNotHasKey('t_name_key', $this->indexes());
    }

    public function testAKeyThatAnotherTablePointsToStaysAConstraint(): void
    {
        $this->createTable();
        $table = self::TABLE;
        $this->pdo()->exec("CREATE TABLE {$table}_child (name varchar(50) REFERENCES $table (name))");
        try {
            $this->indexOrder()->align($this->pdo());
            $this->assertSame('(name)', $this->indexes()['t_name_key']);
        } finally {
            $this->pdo()->exec("DROP TABLE {$table}_child");
        }
    }

    public function testIndexesOfAListTableEndWithItsKeyAndMagentoReadsThemWithoutIt(): void
    {
        $this->createListTable();
        $this->assertSame(3, $this->indexOrder()->align($this->pdo(), self::LIST_TABLE));

        $this->assertSame(
            [
                'g_number' => '(number NULLS FIRST, store_id NULLS FIRST)',
                'g_pkey' => '(id)',
                'g_status' => '(status NULLS FIRST, id)',
                'g_store' => '(store_id NULLS FIRST, id)',
            ],
            $this->indexes(self::LIST_TABLE)
        );
        $this->assertSame(0, $this->indexOrder()->align($this->pdo(), self::LIST_TABLE));

        $this->connection->resetDdlCache(self::LIST_TABLE);
        $columns = array_column($this->connection->getIndexList(self::LIST_TABLE), 'COLUMNS_LIST', 'RELATION_NAME');
        $this->assertSame(['status'], $columns['g_status']);
        $this->assertSame(['store_id'], $columns['g_store']);
        $declared = Bootstrap::getObjectManager()->get(DbSchemaReader::class)->readIndexes(self::LIST_TABLE, 'default');
        $this->assertSame(['status'], array_values($declared['g_status']['column']));
        $this->assertSame(['store_id'], array_values($declared['g_store']['column']));
    }

    /**
     * The select as the adapter sends it: the key after the order, downwards when the list is sorted downwards.
     */
    public function testAListSortedByAColumnWithEqualValuesIsReadFromTheIndex(): void
    {
        $this->createListTable();
        $table = self::LIST_TABLE;
        $this->pdo()->exec(
            "INSERT INTO $table (status, store_id, number) SELECT CASE WHEN i % 40 = 0 THEN NULL ELSE 's' || i % 3 END,"
            . " i % 2, 'n' || i FROM generate_series(1, 6000) i"
        );
        $this->indexOrder()->align($this->pdo(), $table);
        $this->pdo()->exec("ANALYZE $table");
        $this->connection->resetDdlCache($table);

        // Without a status come first, as in MySQL; then the lowest value, its rows by the key.
        $cases = ['status' => ['s2', [40, 80, 120, 160, 200]], 'store_id' => ['1', [2, 4, 6, 8, 10]]];
        foreach ($cases as $column => [$highest, $first]) {
            $up = $this->connection->select()->from($table, ['id'])->order("$column ASC")->limit(5);
            $plan = $this->plan($up->assembleForResult());
            $this->assertMatchesRegularExpression('/Index (Only )?Scan using/', $plan, $column);
            $this->assertStringNotContainsString('Sort', $plan, $column);
            $this->assertSame($first, array_map('intval', $this->connection->fetchCol($up)), $column);

            $down = $this->connection->select()->from($table, ['id', $column])->order("$column DESC")->limit(3);
            $this->assertStringContainsString('NULLS LAST, "' . $table . '"."id" DESC', $down->assembleForResult());
            $plan = $this->plan($down->assembleForResult());
            $this->assertMatchesRegularExpression('/Index (Only )?Scan Backward using/', $plan, $column);
            $this->assertStringNotContainsString('Sort', $plan, $column);
            $rows = $this->connection->fetchAll($down);
            $this->assertSame([$highest, $highest, $highest], array_map('strval', array_column($rows, $column)));
            $ids = array_map('intval', array_column($rows, 'id'));
            $this->assertGreaterThan(5990, $ids[0], 'Equal rows come by the key downwards, as MySQL gives them.');
            $this->assertTrue($ids[0] > $ids[1] && $ids[1] > $ids[2]);
        }
    }

    /**
     * The order grid sorted by status and by order number: the selects that core builds need no sorting of rows.
     */
    public function testTheOrderGridSortedByStatusOrByNumberReadsAnIndex(): void
    {
        $this->indexOrder()->align($this->pdo());
        $this->pdo()->exec('SET enable_seqscan = off; SET enable_bitmapscan = off');
        try {
            foreach (['status' => 'ASC', 'store_id' => 'DESC', 'increment_id' => 'DESC'] as $column => $direction) {
                $grid = Bootstrap::getObjectManager()->create(OrderGrid::class);
                $grid->setOrder($column, $direction)->setPageSize(20)->load();
                $plan = $this->plan($grid->getSelect()->assembleForResult());
                $this->assertMatchesRegularExpression('/Index Scan (Backward )?using "sales_order_grid_/', $plan);
                // Rows with the same status are most of the table; the few with the same order number may be sorted.
                $this->assertStringNotContainsString($column === 'increment_id' ? '->  Sort  (' : 'Sort', $plan, $column);
            }
        } finally {
            $this->pdo()->exec('RESET enable_seqscan; RESET enable_bitmapscan');
        }
    }

    /**
     * The order grid of the admin, newest first: the select that core builds reads the index of the date.
     */
    public function testTheOrderGridSortedByDateReadsTheIndex(): void
    {
        $this->indexOrder()->align($this->pdo());
        $grid = Bootstrap::getObjectManager()->create(OrderGrid::class);
        // The order and the page are written into the select when the grid is loaded.
        $grid->setOrder('created_at', 'DESC')->setPageSize(20)->load();
        $sql = (string) $grid->getSelect();
        $this->assertStringContainsString('DESC NULLS LAST', $sql);

        // The table is empty in a test, and Postgres would read all of an empty table before any index.
        $this->pdo()->exec('SET enable_seqscan = off; SET enable_bitmapscan = off');
        try {
            $this->assertStringContainsString('Index Scan Backward using "sales_order_grid_', $this->plan($sql));
        } finally {
            $this->pdo()->exec('RESET enable_seqscan; RESET enable_bitmapscan');
        }
    }

    private function indexOrder(): IndexOrder
    {
        return Bootstrap::getObjectManager()->get(IndexOrder::class);
    }

    private function createListTable(): void
    {
        $table = self::LIST_TABLE;
        $this->pdo()->exec(
            "CREATE TABLE $table (id serial CONSTRAINT g_pkey PRIMARY KEY, status varchar(32), store_id smallint,"
            . " number varchar(50), CONSTRAINT g_number UNIQUE (number, store_id));"
            . " CREATE INDEX g_status ON $table (status); CREATE INDEX g_store ON $table (store_id)"
        );
    }

    private function createTable(): void
    {
        $table = self::TABLE;
        $this->pdo()->exec(
            "CREATE TABLE $table (id serial CONSTRAINT t_pkey PRIMARY KEY, name varchar(50) CONSTRAINT t_name_key UNIQUE,"
            . ' code varchar(50) NOT NULL, customer_id integer, sort_position numeric, created_at timestamp);'
            . " CREATE INDEX t_created ON $table (created_at); CREATE INDEX t_customer ON $table (customer_id);"
            . " CREATE INDEX t_code_created ON $table (code, created_at);"
            . " CREATE UNIQUE INDEX t_name_code ON $table (name, code);"
            . " CREATE INDEX t_position ON $table (sort_position DESC)"
        );
    }

    /**
     * @return array<string, string> Name of the index => its columns
     */
    private function indexes(string $table = self::TABLE): array
    {
        return $this->pdo()->query(
            "SELECT indexname, substring(indexdef FROM '\\(.*\\)$') FROM pg_indexes WHERE tablename = '"
            . $table . "' ORDER BY indexname"
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    private function plan(string $sql): string
    {
        return implode("\n", $this->pdo()->query('EXPLAIN ' . $sql)->fetchAll(\PDO::FETCH_COLUMN));
    }

    private function pdo(): \PDO
    {
        return $this->connection->getConnection();
    }
}
