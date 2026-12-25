<?php
declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Integration\DB;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\DB\Ddl\Table;
use Magento\Framework\DB\Query\Generator;
use Magento\Framework\DB\TemporaryTableService;
use Magento\Framework\DB\Select;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * The methods we added to core, Magento\Framework\DB\Adapter\SqlDialectInterface, and the changed classes of the
 * database framework. The results are the same on MySQL.
 *
 * @magentoDbIsolation disabled
 * @magentoAppIsolation disabled
 */
class SqlDialectTest extends TestCase
{
    private const TABLE = 'pgcompat_dialect';
    private const COPY = 'pgcompat_dialect_copy';

    /**
     * @var AdapterInterface
     */
    private AdapterInterface $connection;

    protected function setUp(): void
    {
        $this->connection = Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection();
        $this->dropTables();
        $this->connection->createTable(
            $this->connection->newTable(self::TABLE)
                ->addColumn('id', Table::TYPE_INTEGER, null, ['identity' => true, 'nullable' => false, 'primary' => true, 'unsigned' => true])
                ->addColumn('kind', Table::TYPE_TEXT, 20, ['nullable' => true])
                ->addColumn('qty', Table::TYPE_INTEGER, null, ['nullable' => true])
                ->addColumn('at', Table::TYPE_DATETIME, null, ['nullable' => true])
                ->addIndex('PGCOMPAT_DIALECT_QTY', ['qty'], ['type' => AdapterInterface::INDEX_TYPE_UNIQUE])
                ->setComment('Dialect')
        );
        $this->connection->insertMultiple(self::TABLE, [
            ['kind' => 'a', 'qty' => 1, 'at' => '2026-01-02 03:04:05'],
            ['kind' => 'b', 'qty' => 2, 'at' => null],
            ['kind' => 'a', 'qty' => 3, 'at' => null],
        ]);
    }

    protected function tearDown(): void
    {
        $this->dropTables();
    }

    public function testValuesOfAGroupAreJoined(): void
    {
        $select = $this->connection->select()->from(self::TABLE, [
            'all' => $this->connection->getGroupConcatSql('qty', '|', 'qty DESC'),
            'kinds' => $this->connection->getGroupConcatSql('kind', ',', null, true),
        ]);
        $this->assertSame(['all' => '3|2|1', 'kinds' => 'a,b'], $this->connection->fetchRow($select));
    }

    public function testRowsAreSortedByAListOfValues(): void
    {
        $select = $this->connection->select()->from(self::TABLE, ['qty']);
        $byNumber = (clone $select)->order($this->connection->getFieldSql('qty', [2, 3, 1]));
        $this->assertSame([2, 3, 1], array_map('intval', $this->connection->fetchCol($byNumber)));
        $byText = (clone $select)->order([$this->connection->getFieldSql('kind', ['b', 'a']), 'qty']);
        $this->assertSame([2, 1, 3], array_map('intval', $this->connection->fetchCol($byText)));
        $unknownFirst = (clone $select)->order($this->connection->getFieldSql('qty', ['', 3, 1]));
        $this->assertSame([2, 3, 1], array_map('intval', $this->connection->fetchCol($unknownFirst)));
    }

    public function testDifferentTypesMeetInOneUnion(): void
    {
        $selects = [];
        foreach (['kind', 'qty', 'at'] as $column) {
            $selects[] = $this->connection->select()
                ->from(self::TABLE, ['value' => $this->connection->castToText($column)])
                ->where('qty = 1');
        }
        $values = $this->connection->fetchCol($this->connection->select()->union($selects, Select::SQL_UNION_ALL));
        $this->assertEqualsCanonicalizing(['a', '1', '2026-01-02 03:04:05'], $values);
    }

    public function testTableIsCopiedWithItsIndexesAndWithoutRows(): void
    {
        $this->connection->createTableLike(self::COPY, self::TABLE);
        $this->assertSame(
            array_keys($this->connection->describeTable(self::TABLE)),
            array_keys($this->connection->describeTable(self::COPY))
        );
        $this->assertSame([], $this->connection->fetchAll('SELECT * FROM ' . self::COPY));

        $this->connection->insertMultiple(self::COPY, [['qty' => 1], ['qty' => 2]]);
        $this->assertCount(2, array_unique($this->connection->fetchCol('SELECT id FROM ' . self::COPY)));
        $this->expectException(DuplicateException::class);
        $this->connection->insert(self::COPY, ['qty' => 1]);
    }

    public function testTemporaryTableKeepsOneRowPerKey(): void
    {
        $service = Bootstrap::getObjectManager()->create(TemporaryTableService::class);
        $select = $this->connection->select()->from(self::TABLE, ['kind', 'qty'])->where('qty < :limit')->bind(['limit' => 100]);
        $name = $service->createFromSelect($select, $this->connection, ['PRIMARY' => ['kind'], 'KIND' => ['kind', 'qty']]);
        try {
            $this->assertEqualsCanonicalizing(['a', 'b'], $this->connection->fetchCol($this->connection->select()->from($name, 'kind')));
        } finally {
            $service->dropTable($name);
        }
    }

    public function testEveryRowIsReadInBatches(): void
    {
        $select = $this->connection->select()->from(['t' => self::TABLE], ['id']);
        $read = function () use ($select): array {
            $ids = [];
            foreach (Bootstrap::getObjectManager()->create(Generator::class)->generate('id', $select, 2) as $batch) {
                $ids[] = $this->connection->fetchCol($batch);
            }
            return array_merge(...$ids);
        };
        $this->assertCount(3, array_unique($read()));
        $this->connection->delete(self::TABLE);
        $this->assertSame([], $read(), 'An empty table is not an error');
    }

    private function dropTables(): void
    {
        $this->connection->dropTable(self::TABLE);
        $this->connection->dropTable(self::COPY);
    }
}
