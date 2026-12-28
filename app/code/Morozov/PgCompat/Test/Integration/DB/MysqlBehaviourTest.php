<?php
declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Integration\DB;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\DB\Ddl\Table;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What core expects from the database, checked on a real one. Nothing here is specific to Postgres: every test also
 * passes on MySQL, which is how the expected values were verified.
 *
 * @magentoDbIsolation disabled
 * @magentoAppIsolation disabled
 */
class MysqlBehaviourTest extends TestCase
{
    private const TABLE = 'pgcompat_behaviour';
    private const OTHER = 'pgcompat_behaviour_other';

    /**
     * @var AdapterInterface
     */
    private AdapterInterface $connection;

    protected function setUp(): void
    {
        $this->connection = self::connection();
        $this->dropTables();
        $this->connection->createTable(
            $this->connection->newTable(self::TABLE)
                ->addColumn('id', Table::TYPE_INTEGER, null, ['identity' => true, 'nullable' => false, 'primary' => true, 'unsigned' => true])
                ->addColumn('code', Table::TYPE_TEXT, 20, ['nullable' => true])
                ->addColumn('qty', Table::TYPE_INTEGER, null, ['nullable' => false, 'default' => 5])
                ->addColumn('small', Table::TYPE_SMALLINT, null, ['nullable' => true])
                ->addColumn('price', Table::TYPE_DECIMAL, '12,4', ['nullable' => true])
                ->addColumn('at', Table::TYPE_DATETIME, null, ['nullable' => true])
                ->addIndex(
                    'PGCOMPAT_BEHAVIOUR_CODE',
                    ['code'],
                    ['type' => AdapterInterface::INDEX_TYPE_UNIQUE]
                )
                ->setComment('Database behaviour')
        );
        $this->connection->createTable(
            $this->connection->newTable(self::OTHER)
                ->addColumn('id', Table::TYPE_INTEGER, null, ['nullable' => false, 'primary' => true, 'unsigned' => true])
                ->addColumn('name', Table::TYPE_TEXT, 20, ['nullable' => true])
                ->setComment('Second table')
        );
    }

    protected function tearDown(): void
    {
        $this->dropTables();
    }

    #[DataProvider('failingStatements')]
    public function testATransactionGoesOnAfterAnError(string $failing): void
    {
        $this->connection->beginTransaction();
        $this->assertFails($failing);
        $this->connection->insert(self::TABLE, ['code' => 'one']);
        $this->assertFails($failing);
        $this->connection->fetchAll('SELECT * FROM ' . self::TABLE);
        $this->assertFails($failing);
        $this->connection->update(self::TABLE, ['qty' => 7], ['code = ?' => 'one']);
        $this->connection->insert(self::TABLE, ['code' => 'two']);
        $this->assertFails($failing);
        $this->connection->commit();
        $this->assertSame(
            ['one' => 7, 'two' => 5],
            array_map('intval', $this->connection->fetchPairs('SELECT code, qty FROM ' . self::TABLE . ' ORDER BY id'))
        );
    }

    public static function failingStatements(): array
    {
        return [
            'syntax' => ['SELECT FROM WHERE'],
            'table' => ['SELECT * FROM pgcompat_no_such_table'],
            'write' => ['INSERT INTO ' . self::TABLE . ' (no_such_column) VALUES (1)'],
        ];
    }

    private function assertFails(string $sql): void
    {
        try {
            $this->connection->query($sql);
        } catch (\Exception) {
            return;
        }
        $this->fail('No error for ' . $sql);
    }

    public function testSavepointsOfTheApplicationWork(): void
    {
        $this->connection->beginTransaction();
        $this->connection->insert(self::TABLE, ['code' => 'one']);
        $this->connection->query('SAVEPOINT mine');
        $this->connection->insert(self::TABLE, ['code' => 'two']);
        $this->connection->fetchAll('SELECT * FROM ' . self::TABLE);
        $this->connection->insert(self::TABLE, ['code' => 'three']);
        $this->connection->query('ROLLBACK TO SAVEPOINT mine');
        $this->connection->insert(self::TABLE, ['code' => 'four']);
        $this->connection->commit();
        $this->assertSame(['one', 'four'], $this->connection->fetchCol('SELECT code FROM ' . self::TABLE . ' ORDER BY id'));
    }

    /**
     * The same SELECT with other values uses the plan of the first one on Postgres, with the same results.
     */
    public function testRepeatedSelectsFindTheirOwnRows(): void
    {
        $this->fill(5);
        $table = self::TABLE;
        $selects = [
            "SELECT id FROM $table WHERE code = '%s'" => ['c1', 'c2', 'none', 'c3', 'C1'],
            "SELECT id, 'x%1\$s' AS label FROM $table WHERE id IN ('%1\$s', '2') ORDER BY id" => ['1', '3', '9'],
            "SELECT COUNT(*) FROM $table WHERE code LIKE '%s%%'" => ['c', 'c1', 'x', ''],
            "SELECT IFNULL(price, '%s') AS p FROM $table WHERE id = '1'" => ['1', '2.5', '3'],
            "SELECT IF(qty > '%1\$s', 'more', 'less') AS q, COUNT(*) FROM $table GROUP BY IF(qty > '%1\$s', 'more', 'less')"
                => ['1', '100', '2'],
            "SELECT id FROM $table WHERE at IS NULL AND id > '%s' ORDER BY id LIMIT 1" => ['1', '2', '3'],
            "(SELECT '%s' AS v) UNION ALL (SELECT code FROM $table WHERE id = '1')" => ['a', 'b', 'c'],
        ];
        foreach ($selects as $select => $values) {
            foreach ([1, 2, 3] as $time) {
                foreach ($values as $value) {
                    $sql = sprintf($select, $value);
                    // A comment keeps the plan from being shared.
                    $expected = $this->connection->fetchAll($sql . ' /* alone */');
                    $this->assertSame($expected, $this->connection->fetchAll($sql), "$sql, time $time");
                }
            }
        }
    }

    public function testRepeatedSelectsWithBoundValues(): void
    {
        $this->fill(3);
        $select = $this->connection->select()->from(self::TABLE, ['code'])->where('id = :id')->where('qty >= ?', 0);
        foreach ([1, '2', 3, 2, 99] as $id) {
            $expected = $id === 99 ? [] : ["c$id"];
            $this->assertSame($expected, $this->connection->fetchCol($select, ['id' => $id]));
        }
        foreach ([null, 1, null] as $id) {
            $this->assertCount($id ? 1 : 0, $this->connection->fetchAll('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$id]));
        }
    }

    public function testARepeatedSelectSeesAChangedTable(): void
    {
        $this->fill(1);
        $sql = 'SELECT * FROM ' . self::TABLE . " WHERE id = '1'";
        for ($i = 0; $i < 3; $i++) {
            $this->assertArrayNotHasKey('added', $this->connection->fetchRow($sql));
        }
        $this->connection->addColumn(
            self::TABLE,
            'added',
            ['type' => Table::TYPE_INTEGER, 'nullable' => false, 'default' => 7, 'comment' => 'Added']
        );
        for ($i = 0; $i < 3; $i++) {
            $this->assertEquals(7, $this->connection->fetchRow($sql)['added']);
        }
    }

    public function testRepeatedSelectsInATransactionThatFailed(): void
    {
        $sql = 'SELECT code FROM ' . self::TABLE . ' WHERE code = ?';
        $this->connection->beginTransaction();
        foreach (['one', 'two', 'three'] as $code) {
            $this->connection->insert(self::TABLE, ['code' => $code]);
            $this->assertSame($code, $this->connection->fetchOne($sql, [$code]));
            $this->assertFails('SELECT nothing FROM ' . self::TABLE . " WHERE code = '$code'");
        }
        $this->connection->commit();
        $this->assertSame('one', $this->connection->fetchOne($sql, ['one']));
    }

    public function testLastIdOfEveryKindOfInsert(): void
    {
        $this->connection->insert(self::TABLE, ['code' => 'one']);
        $first = (int) $this->connection->lastInsertId(self::TABLE);
        $this->assertSame($first, (int) $this->connection->fetchOne('SELECT id FROM ' . self::TABLE . " WHERE code = 'one'"));
        $this->connection->query('INSERT INTO ' . self::TABLE . " (code, qty) VALUES ('id', 1)");
        $this->assertSame($first + 1, (int) $this->connection->lastInsertId());
        $this->connection->insert(self::TABLE, ['id' => $first + 10, 'code' => 'given']);
        $this->connection->insert(self::TABLE, ['code' => 'after']);
        $this->assertSame($first + 11, (int) $this->connection->lastInsertId(self::TABLE));
        $this->assertSame(1, $this->connection->insert(self::TABLE, ['code' => 'count']));
    }

    public function testSeveralRowsGiveTheFirstId(): void
    {
        $this->assertSame(3, $this->connection->insertMultiple(self::TABLE, $this->codes('a', 'b', 'c')));
        $first = (int) $this->connection->lastInsertId(self::TABLE);
        $this->assertSame(['a', 'b', 'c'], $this->column('code', 'id'));
        $this->assertSame($first, (int) $this->connection->fetchOne("SELECT id FROM " . self::TABLE . " WHERE code = 'a'"));
    }

    public function testNextInsertGivesItsOwnId(): void
    {
        $this->connection->insertMultiple(self::TABLE, $this->codes('a', 'b'));
        $this->connection->insert(self::TABLE, ['code' => 'c']);
        $id = (int) $this->connection->lastInsertId(self::TABLE);
        $this->assertSame($id, (int) $this->connection->fetchOne("SELECT id FROM " . self::TABLE . " WHERE code = 'c'"));
    }

    public function testEmptyIdsAreGenerated(): void
    {
        $this->connection->insertMultiple(self::TABLE, [['id' => null, 'code' => 'a'], ['id' => null, 'code' => 'b']]);
        $this->assertCount(2, array_filter($this->column('id')));
    }

    public function testGivenIdsAreKeptAndTheNextOneIsHigher(): void
    {
        $this->connection->insertMultiple(self::TABLE, [['id' => 50, 'code' => 'a'], ['id' => 51, 'code' => 'b']]);
        $this->connection->insert(self::TABLE, ['code' => 'c']);
        $this->assertSame([50, 51, 52], array_map('intval', $this->column('id')));
    }

    public function testRepeatedKeyLeavesNoneOfTheRows(): void
    {
        try {
            $this->connection->insertMultiple(self::TABLE, $this->codes('a', 'b', 'a'));
            $this->fail('A repeated key must be rejected');
        } catch (DuplicateException) {
            $this->assertSame([], $this->column('code'));
        }
    }

    public function testNullInARequiredColumnOfSeveralRowsIsZero(): void
    {
        $this->connection->insertMultiple(
            self::TABLE,
            [['code' => 'a', 'qty' => 1, 'small' => null], ['code' => 'b', 'qty' => null, 'small' => null]]
        );
        $this->assertGreaterThan(0, (int) $this->connection->lastInsertId(self::TABLE));
        $this->assertSame([1, 0], array_map('intval', $this->column('qty', 'id')));
        $this->assertSame([null, null], $this->column('small', 'id'), 'An optional column stays empty');
    }

    public function testUpdateKeepsNumbersInRangeAndEmptyValuesEmpty(): void
    {
        $this->connection->insertMultiple(
            self::TABLE,
            [['code' => 'a', 'qty' => 99999, 'price' => null], ['code' => 'b', 'qty' => 2, 'price' => 1.5]]
        );
        $this->connection->update(self::TABLE, ['small' => new \Zend_Db_Expr('qty'), 'price' => new \Zend_Db_Expr('price * 2')]);
        $this->assertSame([32767, 2], array_map('intval', $this->column('small', 'id')));
        $this->assertEquals([null, 3], $this->column('price', 'id'));
    }

    public function testLeastAndGreatestOfAnEmptyValueAreEmpty(): void
    {
        $select = $this->connection->select()->from(
            [],
            [
                'least' => $this->connection->getLeastSql(['2', '1']),
                'greatest' => $this->connection->getGreatestSql(['2', '1']),
                'no_least' => $this->connection->getLeastSql(['1', 'NULL']),
                'no_greatest' => $this->connection->getGreatestSql(['1', 'NULL']),
            ]
        );
        $this->assertEquals(
            ['least' => 1, 'greatest' => 2, 'no_least' => null, 'no_greatest' => null],
            $this->connection->fetchRow($select)
        );
    }

    public function testRowsMayHoldExpressions(): void
    {
        $this->connection->insertMultiple(
            self::TABLE,
            [['code' => 'a', 'qty' => new \Zend_Db_Expr('1 + 1')], ['code' => 'b', 'qty' => 7]]
        );
        $this->assertSame([2, 7], array_map('intval', $this->column('qty', 'id')));
    }

    public function testRowsWithDifferentColumnsAreRejected(): void
    {
        $this->expectException(\Zend_Db_Exception::class);
        $this->connection->insertMultiple(self::TABLE, [['code' => 'a', 'qty' => 1], ['code' => 'b']]);
    }

    public function testRolledBackRowsAreGone(): void
    {
        $this->connection->beginTransaction();
        $this->connection->insertMultiple(self::TABLE, $this->codes('a', 'b'));
        $this->connection->rollBack();
        $this->assertSame([], $this->column('code'));
    }

    public function testNumbersThatDoNotFitAreCutToTheLimit(): void
    {
        $this->connection->insertMultiple(self::TABLE, [['code' => 'a', 'small' => 1], ['code' => 'b', 'small' => 99999]]);
        $this->assertSame([1, 32767], array_map('intval', $this->column('small', 'id')));
    }

    public function testLongTextIsCut(): void
    {
        $this->connection->insert(self::TABLE, ['code' => str_repeat('x', 30)]);
        $this->assertSame([str_repeat('x', 20)], $this->column('code'));
    }

    public function testBooleansAndEmptyTextGoIntoNumberColumns(): void
    {
        $this->connection->insert(self::TABLE, ['code' => 'a', 'qty' => true, 'small' => false]);
        $this->connection->insert(self::TABLE, ['code' => 'b', 'qty' => '', 'small' => '12 pcs']);
        $this->assertSame([1, 0], array_map('intval', $this->column('qty', 'id')));
        $this->assertSame([0, 12], array_map('intval', $this->column('small', 'id')));
    }

    /**
     * Lists of 1000 and more ids are written in another way, see LongIdList.
     */
    public function testLongListOfIdsFindsTheSameRows(): void
    {
        $this->fill(2400);
        $ids = $this->connection->fetchCol('SELECT id FROM ' . self::TABLE . ' ORDER BY id');
        $lists = [
            'all' => $ids,
            'with gaps' => array_values(array_filter($ids, static fn ($id) => $id % 3 !== 0)),
            'ids that do not exist' => array_merge($ids, range(max($ids) + 1, max($ids) + 100)),
            'short' => array_slice($ids, 0, 10),
        ];
        foreach ($lists as $name => $list) {
            $select = $this->connection->select()->from(['t' => self::TABLE], ['id'])->order('t.id')
                ->where('t.id IN (?)', $list, \Zend_Db::INT_TYPE);
            $this->assertEquals(array_values(array_intersect($ids, $list)), $this->connection->fetchCol($select), $name);
            $select = $this->connection->select()->from(['t' => self::TABLE], ['id'])->order('t.id')
                ->where('t.id NOT IN (?)', $list, \Zend_Db::INT_TYPE);
            $this->assertEquals(array_values(array_diff($ids, $list)), $this->connection->fetchCol($select), "not $name");
        }
    }

    public function testLongListOfIdsWorksInADeleteWithOtherConditions(): void
    {
        $this->fill(1500);
        $ids = $this->connection->fetchCol('SELECT id FROM ' . self::TABLE . ' ORDER BY id');
        $where = $this->connection->quoteInto('id IN (?)', array_slice($ids, 0, 1200), \Zend_Db::INT_TYPE);
        $this->assertSame(1201, $this->connection->delete(self::TABLE, "$where OR id = " . end($ids)));
    }

    public function testSecondInsertUpdatesTheRow(): void
    {
        $this->connection->insertOnDuplicate(self::TABLE, ['code' => 'a', 'qty' => 1], ['qty']);
        $this->connection->insertOnDuplicate(self::TABLE, [['code' => 'a', 'qty' => 9], ['code' => 'b', 'qty' => 9]], ['qty']);
        $this->assertSame([9, 9], array_map('intval', $this->column('qty', 'code')));
        $this->connection->insertOnDuplicate(
            self::TABLE,
            ['code' => 'a', 'qty' => 1],
            ['qty' => new \Zend_Db_Expr('qty + VALUES(qty)')]
        );
        $this->assertSame([10, 9], array_map('intval', $this->column('qty', 'code')));
    }

    public function testNewRowsGetIdsInTheGivenOrder(): void
    {
        $rows = [['code' => 'long', 'qty' => 1], ['code' => 'b', 'qty' => 2], ['code' => 'a', 'qty' => 3]];
        $this->connection->insertOnDuplicate(self::TABLE, $rows, ['qty']);
        $this->assertSame(['long', 'b', 'a'], $this->column('code', 'id'));
    }

    public function testSameKeyTwiceInOneInsertKeepsTheLastRow(): void
    {
        $this->connection->insertOnDuplicate(
            self::TABLE,
            [['code' => 'a', 'qty' => 1], ['code' => 'a', 'qty' => 2]],
            ['qty']
        );
        $this->assertSame([2], array_map('intval', $this->column('qty')));
    }

    public function testExistingRowsAreIgnored(): void
    {
        $this->connection->insert(self::TABLE, ['code' => 'a', 'qty' => 1]);
        $this->connection->insertArray(
            self::TABLE,
            ['code', 'qty'],
            [['a', 7], ['b', 7]],
            AdapterInterface::INSERT_IGNORE
        );
        $this->assertSame([1, 7], array_map('intval', $this->column('qty', 'code')));
    }

    public function testRowsAreUpdatedAndDeletedThroughAJoin(): void
    {
        $this->connection->insertMultiple(self::TABLE, [['id' => 1, 'code' => 'a'], ['id' => 2, 'code' => 'b']]);
        $this->connection->insert(self::OTHER, ['id' => 2, 'name' => 'new']);
        $select = $this->connection->select()->join(['o' => self::OTHER], 'o.id = t.id', ['code' => 'name']);
        $this->connection->query($this->connection->updateFromSelect($select, ['t' => self::TABLE]));
        $this->assertSame(['a', 'new'], $this->column('code', 'id'));

        $select = $this->connection->select()->from(['t' => self::TABLE], [])->join(['o' => self::OTHER], 'o.id = t.id', []);
        $this->connection->query($this->connection->deleteFromSelect($select, 't'));
        $this->assertSame(['a'], $this->column('code'));
    }

    public function testGroupedSelectMayReturnOtherColumnsAndFilterByAlias(): void
    {
        $this->connection->insertMultiple(
            self::TABLE,
            [['code' => 'a', 'qty' => 1, 'small' => 3], ['code' => 'b', 'qty' => 1, 'small' => 3], ['code' => 'c', 'qty' => 2, 'small' => 4]]
        );
        $select = $this->connection->select()
            ->from(self::TABLE, ['qty', 'small', 'rows_count' => new \Zend_Db_Expr('COUNT(*)')])
            ->group('qty')
            ->having('rows_count > ?', 1);
        $this->assertEquals([['qty' => 1, 'small' => 3, 'rows_count' => 2]], $this->connection->fetchAll($select));
    }

    public function testNullComesFirst(): void
    {
        $this->connection->insertMultiple(
            self::TABLE,
            [['code' => 'a', 'small' => 1], ['code' => 'b', 'small' => null]]
        );
        $select = $this->connection->select()->from(self::TABLE, ['code']);
        $this->assertSame(['b', 'a'], $this->connection->fetchCol((clone $select)->order('small ASC')));
        $this->assertSame(['a', 'b'], $this->connection->fetchCol((clone $select)->order('small DESC')));
    }

    public function testSearchIgnoresCaseAndReadsNumbersAsText(): void
    {
        $this->connection->insert(self::TABLE, ['code' => 'Blue Shirt', 'qty' => 1234]);
        foreach ([['code', '%blue%'], ['qty', '%23%']] as [$column, $text]) {
            $select = $this->connection->select()->from(self::TABLE, ['code'])
                ->where($this->connection->prepareSqlCondition($column, ['like' => $text]));
            $this->assertSame(['Blue Shirt'], $this->connection->fetchCol($select), $column);
        }
    }

    public function testTextComparedWithAnIdIsReadAsANumber(): void
    {
        $this->connection->insert(self::TABLE, ['id' => 12, 'code' => 'a']);
        $select = $this->connection->select()->from(self::TABLE, ['code']);
        $this->assertSame('a', $this->connection->fetchOne((clone $select)->where('id = ?', '12abc')));
        $this->assertFalse($this->connection->fetchOne((clone $select)->where('id = ?', 'abc')));
        $this->assertFalse($this->connection->fetchOne((clone $select)->where('id = ?', '')));
    }

    public function testStatementsWrittenForMysqlRun(): void
    {
        $this->connection->query("INSERT INTO `pgcompat_behaviour` (`code`, `qty`) VALUES ('a', 1)");
        $this->connection->query(
            "INSERT INTO `pgcompat_behaviour` (`code`, `qty`) VALUES ('a', 4) ON DUPLICATE KEY UPDATE `qty` = `qty` + VALUES(`qty`)"
        );
        $this->connection->query("INSERT IGNORE INTO `pgcompat_behaviour` (`code`, `qty`) VALUES ('a', 100)");
        $this->assertSame([5], array_map('intval', $this->column('qty')));
        $this->connection->query(
            "INSERT INTO pgcompat_behaviour (code, qty, small) VALUES ('a', 7, 3)"
            . " ON DUPLICATE KEY UPDATE small = VALUES(small), code = CONCAT(code, ',', 'b')"
        );
        $this->assertSame([5], array_map('intval', $this->column('qty')), 'Only the named columns are updated');
        $this->assertSame([3], array_map('intval', $this->column('small')));
        $this->assertSame(['a,b'], $this->column('code'));
        $this->assertContains(self::TABLE, $this->connection->fetchCol('SHOW TABLES'));
    }

    public function testDroppingATemporaryTableKeepsThePermanentOne(): void
    {
        $this->connection->dropTemporaryTable(self::TABLE);
        $this->assertTrue($this->connection->isTableExists(self::TABLE));
    }

    public function testDroppingAColumnKeepsTheRestOfTheIndex(): void
    {
        $this->connection->addIndex(self::TABLE, 'PGCOMPAT_BEHAVIOUR_TWO', ['qty', 'small']);
        $this->connection->dropColumn(self::TABLE, 'small');
        $this->connection->resetDdlCache(self::TABLE);
        $indexes = $this->connection->getIndexList(self::TABLE);
        $this->assertSame(['qty'], $indexes['PGCOMPAT_BEHAVIOUR_TWO']['COLUMNS_LIST']);
    }

    private function codes(string ...$codes): array
    {
        return array_map(static fn (string $code) => ['code' => $code, 'qty' => 1], $codes);
    }

    private function fill(int $rows): void
    {
        $this->connection->insertMultiple(
            self::TABLE,
            array_map(static fn (int $i) => ['code' => "c$i", 'qty' => $i], range(1, $rows))
        );
    }

    private function column(string $column, string $order = 'id'): array
    {
        return $this->connection->fetchCol(sprintf('SELECT %s FROM %s ORDER BY %s', $column, self::TABLE, $order));
    }

    private function dropTables(): void
    {
        $this->connection->dropTable(self::TABLE);
        $this->connection->dropTable(self::OTHER);
    }

    private static function connection(): AdapterInterface
    {
        return Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection();
    }
}
