<?php
declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Integration\DB;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Ddl\Table;
use Magento\Framework\DB\Select;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Queries that MySQL accepts and Postgres does not, or answers in another way. Each one gives the same result on both.
 *
 * @magentoDbIsolation disabled
 * @magentoAppIsolation disabled
 */
class MysqlSyntaxTest extends TestCase
{
    private const TABLE = 'pgcompat_syntax';
    private const OTHER = 'pgcompat_syntax_other';

    /**
     * @var AdapterInterface
     */
    private AdapterInterface $connection;

    protected function setUp(): void
    {
        $this->connection = Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection();
        $this->tearDown();
        $unique = ['type' => AdapterInterface::INDEX_TYPE_UNIQUE];
        $this->connection->createTable(
            $this->connection->newTable(self::TABLE)
                ->addColumn('id', Table::TYPE_INTEGER, null, ['identity' => true, 'nullable' => false, 'primary' => true])
                ->addColumn('code', Table::TYPE_TEXT, 20, ['nullable' => true])
                ->addColumn('sku', Table::TYPE_TEXT, 20, ['nullable' => true])
                ->addColumn('qty', Table::TYPE_INTEGER, null, ['nullable' => false, 'default' => 0])
                ->addColumn('options', Table::TYPE_TEXT, 50, ['nullable' => true])
                ->addColumn('body', Table::TYPE_BLOB, 1000, ['nullable' => true])
                ->addColumn('at', Table::TYPE_DATETIME, null, ['nullable' => true])
                ->addColumn('created_at', Table::TYPE_TIMESTAMP, null, ['nullable' => false, 'default' => Table::TIMESTAMP_INIT])
                ->addColumn('updated_at', Table::TYPE_TIMESTAMP, null, ['nullable' => false, 'default' => Table::TIMESTAMP_INIT_UPDATE])
                ->addIndex('PGCOMPAT_SYNTAX_CODE', ['code'], $unique)
                ->addIndex('PGCOMPAT_SYNTAX_SKU', ['sku'], $unique)
                ->setComment('Syntax')
        );
        $this->connection->createTable(
            $this->connection->newTable(self::OTHER)
                ->addColumn('id', Table::TYPE_INTEGER, null, ['identity' => true, 'nullable' => false, 'primary' => true])
                ->addColumn('code', Table::TYPE_TEXT, 20, ['nullable' => true])
                ->setComment('Second table')
        );
        $this->connection->insertMultiple(self::TABLE, [
            ['id' => 1, 'code' => 'a', 'sku' => 's1', 'qty' => 1, 'options' => '1,12', 'at' => '2026-01-01 00:00:00'],
            ['id' => 2, 'code' => 'b', 'sku' => 's2', 'qty' => 1, 'options' => '2', 'at' => '2026-01-10 00:00:00'],
            ['id' => 3, 'code' => 'c', 'sku' => 's3', 'qty' => 0, 'options' => '', 'at' => null],
        ]);
        $this->connection->insertMultiple(self::OTHER, [['id' => 1, 'code' => 'x'], ['id' => 2, 'code' => 'y']]);
    }

    protected function tearDown(): void
    {
        $this->connection->dropTable(self::TABLE);
        $this->connection->dropTable(self::OTHER);
    }

    /**
     * @param string $condition Condition written the way extensions and core write it
     * @param int[] $ids Rows it finds
     */
    #[DataProvider('conditions')]
    public function testConditionFindsRows(string $condition, array $ids): void
    {
        $sql = "SELECT id FROM pgcompat_syntax WHERE $condition ORDER BY id";
        $this->assertEquals($ids, $this->connection->fetchCol($sql));
    }

    public static function conditions(): array
    {
        return [
            'value in a list' => ["FIND_IN_SET('12', options)", [1]],
            'names in backticks' => ['`pgcompat_syntax`.`code` = \'a\'', [1]],
            'empty text in double quotes' => ['options != ""', [1, 2]],
            'date in double quotes' => ['at < "2026-01-05"', [1]],
            'text in double quotes' => ['code = "b"', [2]],
            'interval' => ["at + INTERVAL 5 DAY < '2026-01-10'", [1]],
            'date_add' => ["DATE_ADD(at, INTERVAL 1 MONTH) > '2026-02-05'", [2]],
            'pattern' => ["code REGEXP '^[ab]$'", [1, 2]],
            'like on a date' => ["at LIKE '2026-01-1%'", [2]],
            'number as a condition' => ['(qty)', [1, 2]],
            'IF' => ['IF(qty = 1, id, 0) > 1', [2]],
            'IFNULL' => ["IFNULL(at, '2030-01-01') > '2029-01-01'", [3]],
            'division by zero' => ['1 / NULLIF(qty, 0) IS NULL', [3]],
        ];
    }

    /**
     * @param \Closure $change Gets the select from the table under the alias "t"
     */
    #[DataProvider('selects')]
    public function testSelectGivesRows(\Closure $change, array $expected): void
    {
        $select = $this->connection->select()->from(['t' => self::TABLE], []);
        $this->assertEquals($expected, $this->connection->fetchAll($change($select, $this->connection) ?? $select));
    }

    public static function selects(): array
    {
        $expr = static fn (string $sql) => new \Zend_Db_Expr($sql);
        $join = static fn (Select $select) => $select->join(['o' => self::OTHER], 'o.id = t.id', []);
        return [
            'total next to a column' => [
                static fn (Select $s) => $s->columns(['c' => $expr('COUNT(*)')])->columns(['small' => $expr('MIN(id)'), 'at'])
                    ->where('id = 1')->order('code'),
                [['c' => 1, 'small' => 1, 'at' => '2026-01-01 00:00:00']],
            ],
            'HAVING without groups' => [
                static fn (Select $s) => $s->columns(['id', 'twice' => $expr('id * 2')])->having('twice > ?', 4),
                [['id' => 3, 'twice' => 6]],
            ],
            'HAVING with a column that is not grouped' => [
                static fn (Select $s) => $s->columns(['qty', 'code'])->group('t.qty')->having("t.code = 'c'"),
                [['qty' => 0, 'code' => 'c']],
            ],
            'alias inside an expression in the order' => [
                static fn (Select $s) => $s->columns(['id', 'n' => $expr('id * 2')])->order($expr('n % 4 DESC'))->order('id'),
                [['id' => 1, 'n' => 2], ['id' => 3, 'n' => 6], ['id' => 2, 'n' => 4]],
            ],
            'group by a column that two tables have' => [
                static fn (Select $s) => $join($s)->columns(['code' => 't.code'])->group('code'),
                [['code' => 'a'], ['code' => 'b']],
            ],
            'getCheckSql in the order' => [
                static fn (Select $s, AdapterInterface $c) => $s->columns(['id'])
                    ->order($c->getCheckSql('qty = 0', '0', '1'))->order('id'),
                [['id' => 3], ['id' => 1], ['id' => 2]],
            ],
            'a number as the condition of getCheckSql' => [
                static fn (Select $s, AdapterInterface $c) => $s
                    ->columns(['id', 'v' => $c->getCheckSql('qty', "'yes'", "'no'")])->where('id > 1')->order('id'),
                [['id' => 2, 'v' => 'yes'], ['id' => 3, 'v' => 'no']],
            ],
            'alias with capital letters' => [
                static fn (Select $s, AdapterInterface $c) => $c->select()
                    ->from(['mainTable' => self::TABLE], ['id'])->where($expr('mainTable.qty = 0')),
                [['id' => 3]],
            ],
            'empty id among others' => [
                static fn (Select $s) => $s->columns(['id'])->where('id IN (?)', ['', '2']),
                [['id' => 2]],
            ],
            'every id but an empty one' => [
                static fn (Select $s) => $s->columns(['c' => $expr('COUNT(*)')])->where('id != ?', ''),
                [['c' => 3]],
            ],
            'number compared with a text' => [
                static fn (Select $s) => $s->columns(['id'])->where('t.id = t.options AND t.id > 1'),
                [['id' => 2]],
            ],
        ];
    }

    public function testDistinctRowsAreSortedByAnotherColumn(): void
    {
        $select = $this->connection->select()->distinct()->from(self::TABLE, ['code'])->order('at DESC');
        $this->assertSame(['b', 'a', 'c'], $this->connection->fetchCol($select));
    }

    public function testRowsKeepTheirPlaceAfterAnUpdate(): void
    {
        $this->connection->update(self::TABLE, ['qty' => 5], 'id = 1');
        $this->assertEquals([1, 2, 3], $this->connection->fetchCol($this->connection->select()->from(self::TABLE, ['id'])));
    }

    public function testInsertUpdatesTheRowWithAnyOfTheUniqueKeys(): void
    {
        $this->connection->insertOnDuplicate(self::TABLE, ['code' => 'a', 'sku' => 's1', 'qty' => 7], ['qty']);
        $this->connection->insertOnDuplicate(self::TABLE, ['code' => 'new', 'sku' => 's2', 'qty' => 8], ['qty']);
        $this->connection->insertOnDuplicate(self::TABLE, ['code' => 'c', 'sku' => 'new', 'qty' => 9], ['qty']);
        $this->assertEquals([1 => 7, 2 => 8, 3 => 9], $this->pairs('qty'));
    }

    public function testUpdateAndDeleteWrittenForMysqlRun(): void
    {
        $this->connection->query(
            'UPDATE pgcompat_syntax AS t INNER JOIN pgcompat_syntax_other AS o ON o.id = t.id SET t.code = o.code'
        );
        $this->assertSame([1 => 'x', 2 => 'y', 3 => 'c'], $this->pairs('code'));
        $this->connection->query('DELETE FROM pgcompat_syntax ORDER BY id LIMIT 2');
        $this->assertSame([3 => 'c'], $this->pairs('code'));
    }

    public function testNextIdFollowsCopiedRows(): void
    {
        $this->connection->delete(self::OTHER);
        $this->connection->query('INSERT INTO pgcompat_syntax_other (id, code) SELECT id, code FROM pgcompat_syntax');
        $this->connection->insert(self::OTHER, ['code' => 'next']);
        $this->assertGreaterThan(3, (int) $this->connection->fetchOne("SELECT id FROM pgcompat_syntax_other WHERE code = 'next'"));
    }

    public function testUpdateTimeIsSetByTheDatabase(): void
    {
        $old = '2020-01-01 00:00:00';
        $this->connection->update(self::TABLE, ['updated_at' => $old]);
        $this->assertSame([$old, $old, $old], array_values($this->pairs('updated_at')), 'A given time is kept');
        $this->connection->update(self::TABLE, ['qty' => 1], 'id = 1');
        $this->assertSame($old, $this->pairs('updated_at')[1], 'Nothing has changed');
        $this->connection->update(self::TABLE, ['qty' => 2], 'id = 1');
        $times = $this->pairs('updated_at');
        $this->assertGreaterThan($old, $times[1]);
        $this->assertSame($old, $times[2]);
    }

    public function testTimesHaveWholeSeconds(): void
    {
        $this->connection->update(self::TABLE, ['at' => new \Zend_Db_Expr('CURRENT_TIMESTAMP')], 'id = 1');
        foreach (['at', 'created_at', 'updated_at'] as $column) {
            $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $this->pairs($column)[1], $column);
        }
    }

    public function testDateMayDependOnACondition(): void
    {
        $date = $this->connection->getCaseSql('id', [1 => "'2026-05-01 00:00:00'", 2 => "'2026-06-01 00:00:00'"], 'at');
        $this->connection->update(self::TABLE, ['at' => $date], 'id < 3');
        $this->assertSame([1 => '2026-05-01 00:00:00', 2 => '2026-06-01 00:00:00', 3 => null], $this->pairs('at'));
    }

    public function testBinaryValueIsReadAsItWasWritten(): void
    {
        $value = "\x00\xff'\\binary";
        $this->connection->insert(self::TABLE, ['code' => 'bin', 'body' => $value]);
        $select = $this->connection->select()->from(self::TABLE, ['body'])->where('code = ?', 'bin');
        $this->assertSame($value, $this->connection->fetchOne($select));
        $this->assertSame(['body' => $value], $this->connection->fetchRow($select));
    }

    public function testIndexKeepsTheNameItWasGiven(): void
    {
        $indexes = $this->connection->getIndexList(self::TABLE);
        $this->assertArrayHasKey('PGCOMPAT_SYNTAX_CODE', $indexes);
        $this->connection->dropIndex(self::TABLE, 'PGCOMPAT_SYNTAX_CODE');
        $this->connection->resetDdlCache(self::TABLE);
        $this->assertArrayNotHasKey('PGCOMPAT_SYNTAX_CODE', $this->connection->getIndexList(self::TABLE));
    }

    public function testServiceStatementsRun(): void
    {
        foreach (['OPTIMIZE TABLE pgcompat_syntax', 'ANALYZE TABLE pgcompat_syntax', 'SHOW TRIGGERS'] as $sql) {
            $this->assertInstanceOf(\Zend_Db_Statement_Interface::class, $this->connection->query($sql), $sql);
        }
        $plan = $this->connection->fetchAll('EXPLAIN SELECT * FROM pgcompat_syntax');
        $this->assertArrayHasKey('rows', $plan[0]);
    }

    private function pairs(string $column): array
    {
        return $this->connection->fetchPairs("SELECT id, $column FROM pgcompat_syntax ORDER BY id");
    }
}
