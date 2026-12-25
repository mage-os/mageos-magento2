<?php

declare(strict_types=1);

// phpcs:disable Magento2.Commenting.ClassPropertyPHPDocFormatting -- the rule does not know combined types
// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\DB\Adapter\Pdo;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\DB\Ddl\Table;
use Magento\Framework\DB\LoggerInterface;
use Magento\Framework\DB\Select;
use Morozov\PgCompat\DB\SelectFactory;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Setup\SchemaListener;
use Magento\Framework\Stdlib\DateTime;
use Magento\Framework\Stdlib\StringUtils;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;
use Morozov\PgCompat\DB\Connection\BindCoercer;
use Morozov\PgCompat\DB\Connection\CompatBootstrap;
use Morozov\PgCompat\DB\Connection\ConnectionFactory;
use Morozov\PgCompat\DB\Connection\DdlCache;
use Morozov\PgCompat\DB\Connection\EmptyIdCondition;
use Morozov\PgCompat\DB\Connection\ExceptionMapper;
use Morozov\PgCompat\DB\Connection\IdentitySynchronizer;
use Morozov\PgCompat\DB\Connection\QueryRewriter;
use Morozov\PgCompat\DB\Dialect\ColumnDefinitionBuilder;
use Morozov\PgCompat\DB\Dialect\IndexDefinitionBuilder;
use Morozov\PgCompat\DB\Dialect\MysqlSyntax;
use Morozov\PgCompat\DB\Dialect\NameResolver;
use Morozov\PgCompat\DB\Dialect\SelectWriteSql;
use Morozov\PgCompat\DB\Dialect\SqlExpressions;
use Morozov\PgCompat\DB\Dialect\TableSql;
use Morozov\PgCompat\DB\Dialect\ListTables;
use Morozov\PgCompat\DB\Dialect\TableTuning;
use Morozov\PgCompat\DB\Dialect\TypeMapper;
use Morozov\PgCompat\DB\Dialect\UpsertBuilder;
use Morozov\PgCompat\DB\Introspection\SchemaIntrospector;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface as PsrLogger;

class PostgresAdapterTest extends TestCase
{
    /**
     * @var \PDO&MockObject
     */
    private \PDO&MockObject $pdo;

    /**
     * @var CompatBootstrap
     */
    private CompatBootstrap $bootstrap;

    /**
     * @var PsrLogger&MockObject
     */
    private PsrLogger&MockObject $sqlLogger;

    /**
     * @var TableTuning&MockObject
     */
    private TableTuning&MockObject $tableTuning;

    protected function setUp(): void
    {
        $this->pdo = $this->createMock(\PDO::class);
        $this->pdo->method('quote')->willReturnCallback(
            static fn (string $v) => "'" . str_replace("'", "''", $v) . "'"
        );
        $this->pdo->method('beginTransaction')->willReturn(true);
        $this->pdo->method('commit')->willReturn(true);
        $this->pdo->method('rollBack')->willReturn(true);
        $this->pdo->method('exec')->willReturn(0);
        $citext = $this->createMock(\PDOStatement::class);
        $citext->method('fetchColumn')->willReturn(false);
        $this->pdo->method('query')->willReturn($citext);

        $this->bootstrap = new CompatBootstrap();
        $this->bootstrap->ensure($this->pdo, static fn () => null);
        $this->sqlLogger = $this->createMock(PsrLogger::class);
        $this->tableTuning = $this->createMock(TableTuning::class);
    }

    public function testDialectExpressionsAndQuotes(): void
    {
        $adapter = $this->adapter();
        $this->assertSame('CASE WHEN a != 0 THEN 1 ELSE 0 END', (string) $adapter->getCheckSql('a', '1', '0'));
        $this->assertSame('COALESCE(x, 0)', (string) $adapter->getIfNullSql('x'));
        $this->assertSame('CASE s WHEN 1 THEN a ELSE z END', (string) $adapter->getCaseSql('s', [1 => 'a'], 'z'));
        $this->assertSame('(a || b)', (string) $adapter->getConcatSql(['a', 'b']));
        $this->assertSame('LENGTH(sku)', (string) $adapter->getLengthSql('sku'));
        $this->assertSame("string_agg(sku::text, ',')", (string) $adapter->getGroupConcatSql('sku'));
        $this->assertSame(
            "(CASE s WHEN '1' THEN 1 WHEN '2' THEN 2 ELSE 0 END)",
            (string) $adapter->getFieldSql('s', [1, 2])
        );
        $this->assertSame('(v)::text', (string) $adapter->castToText('v'));
        $this->assertSame('CASE WHEN num_nulls(1, 2) = 0 THEN LEAST(1, 2) END', (string) $adapter->getLeastSql(['1', '2']));
        $this->assertSame('CASE WHEN num_nulls(1, 2) = 0 THEN GREATEST(1, 2) END', (string) $adapter->getGreatestSql(['1', '2']));
        $this->assertSame('NOW()', $adapter->quoteIdentifier(new \Zend_Db_Expr('NOW()')));
        $this->assertSame('"id; DROP TABLE t --"', $adapter->quoteIdentifier('id; DROP TABLE t --'));
        $this->assertSame('"a"" (b"', $adapter->quoteIdentifier('a" (b'));
        $this->assertSame('"entity_id"', $adapter->quoteIdentifier('entity_id'));
        $this->assertSame('id IN (NULL)', $adapter->quoteInto('id IN (?)', []));
        $this->assertSame('', $adapter->getCreateTable('t'));
        $this->assertSame('raw', $adapter->decodeVarbinary('raw'));
        $this->assertSame($adapter, $adapter->disableTableKeys('t'));
        $this->assertSame($adapter, $adapter->enableTableKeys('t'));
        $this->assertSame($adapter, $adapter->startSetup());
        $this->assertSame($adapter, $adapter->endSetup());
        $this->assertFalse($adapter->supportStraightJoin());
        $this->assertSame('SELECT 1 FOR UPDATE', $adapter->forUpdate('SELECT 1'));
        $this->assertSame('catalog_product_entity', $adapter->getTableName('catalog_product_entity'));
        $this->assertNotEmpty($adapter->getIndexName('sales_order', ['status']));
        $this->assertNotEmpty($adapter->getForeignKeyName('a', 'id', 'b', 'id'));
        $this->assertStringContainsString('trg_', $adapter->getTriggerName('t', 'after', 'insert'));
    }

    public function testAListTableIsKnownByTheEndOfItsName(): void
    {
        $adapter = $this->adapter();
        $this->assertTrue($adapter->isListTable('prefix_sales_order_grid'));
        $this->assertFalse($adapter->isListTable('sales_order'));
        $this->assertFalse($adapter->isListTable('sales_order_grid_archive'));
    }

    public function testColumnNameAsConditionIsComparedWithZero(): void
    {
        $adapter = $this->adapter();
        $this->assertStringContainsString('t.can_change != 0', (string) $adapter->getCheckSql('t.can_change', 1, 0));
        $this->assertStringNotContainsString('!= 0', (string) $adapter->getCheckSql('t.qty > 1', 1, 0));
    }

    public function testOnlyOwnExpressionsAreRecognized(): void
    {
        $adapter = $this->adapter();
        $sql = (string) $adapter->getCheckSql('a > 1', 'b', 'c');
        $this->assertTrue($adapter->isGeneratedExpression($sql));
        $this->assertFalse($adapter->isGeneratedExpression($sql . ', 1'));
        for ($i = 0; $i < 1000; $i++) {
            $adapter->getCheckSql('a > ' . ($i + 2), 'b', 'c');
        }
        $this->assertFalse($adapter->isGeneratedExpression($sql), 'Memory of a long process must not grow');
    }

    public function testSelectUsesFactory(): void
    {
        $select = $this->createMock(Select::class);
        $factory = $this->createMock(SelectFactory::class);
        $adapter = $this->adapter(selectFactory: $factory);
        $factory->expects($this->once())->method('create')->with($adapter)->willReturn($select);
        $this->assertSame($select, $adapter->select());
    }

    public function testDescribeTableCachesIntrospectorUntilReset(): void
    {
        $adapter = $this->adapter(onlyMethods: ['fetchAll']);
        $adapter->expects($this->exactly(2))
            ->method('fetchAll')
            ->willReturn([$this->catalogColumnRow()]);
        $first = $adapter->describeTable('catalog_product_entity');
        $this->assertSame($first, $adapter->describeTable('catalog_product_entity'));
        $this->assertTrue($adapter->tableColumnExists('catalog_product_entity', 'sku'));
        $this->assertFalse($adapter->tableColumnExists('catalog_product_entity', 'missing'));
        $adapter->resetDdlCache('catalog_product_entity');
        $this->assertSame('sku', $adapter->describeTable('catalog_product_entity')['sku']['COLUMN_NAME']);
    }

    public function testIndexAndPrimaryKeyMethods(): void
    {
        $adapter = $this->adapter(onlyMethods: ['fetchAll', 'fetchOne']);
        $adapter->method('fetchOne')->willReturn('1');
        $adapter->method('fetchAll')->willReturn([
            ['key_name' => 't_pkey', 'index_type' => 'primary', 'is_constraint' => 0, 'column_name' => 'entity_id'],
        ]);
        $this->assertTrue($adapter->isTableExists('t'));
        $this->assertSame(['entity_id'], $adapter->getIndexList('t')['PRIMARY']['COLUMNS_LIST']);
        $this->assertSame('PRIMARY', $adapter->getPrimaryKeyName('t'));
        $this->assertSame('entity_id', $adapter->getAutoIncrementField('t'));
    }

    public function testDdlSqlGoesThroughQuery(): void
    {
        $adapter = $this->queryAdapter();
        $sql = [];
        $adapter->method('query')->willReturnCallback(function ($statement) use (&$sql) {
            $sql[] = (string) $statement;
            $stmt = $this->createMock(\Zend_Db_Statement_Interface::class);
            $stmt->method('rowCount')->willReturn(1);
            return $stmt;
        });

        $adapter->createTableLike('new_table', 'old_table');
        $adapter->createTemporaryTableLike('tmp', 'old_table', true);
        $adapter->dropTable('gone');
        $adapter->dropTemporaryTable('tmp');
        $adapter->truncateTable('t');
        $adapter->renameTablesBatch([['oldName' => 'a', 'newName' => 'b']]);
        $adapter->createTemporaryTableFromSelect('tmp2', [], $this->selectMock('SELECT 1'));
        $adapter->createTemporaryTableFromSelect(
            'tmp3',
            ['PRIMARY KEY("id")', 'INDEX "A" USING HASH("a","b")'],
            $this->selectMock('SELECT 2')
        );
        $adapter->purgeOrphanRecords('child', 'parent_id', 'parent', 'entity_id');

        $joined = implode("\n", $sql);
        $this->assertStringContainsString('CREATE TABLE "new_table" (LIKE "old_table"', $joined);
        $this->assertStringContainsString('CREATE TEMPORARY TABLE IF NOT EXISTS "tmp" (LIKE "old_table" INCLUDING ALL)', $joined);
        $this->assertStringContainsString('DROP TABLE IF EXISTS "gone" CASCADE', $joined);
        $this->assertStringContainsString('DROP TABLE IF EXISTS pg_temp."tmp"', $joined);
        $this->assertStringContainsString("TRUNCATE TABLE \"t\" RESTART IDENTITY\n", $joined);
        $this->assertStringContainsString('ALTER TABLE "a" RENAME TO "b"', $joined);
        $this->assertStringContainsString('CREATE TEMPORARY TABLE "tmp2" AS SELECT 1', $joined);
        $this->assertStringContainsString(
            'CREATE TEMPORARY TABLE "tmp3" AS SELECT DISTINCT ON ("id") * FROM (SELECT 2) AS source',
            $joined
        );
        $this->assertStringContainsString('CREATE UNIQUE INDEX ON "tmp3" ("id")', $joined);
        $this->assertStringContainsString('CREATE INDEX ON "tmp3" ("a","b")', $joined);
        $this->assertStringContainsString('DELETE FROM "child" AS p WHERE NOT EXISTS', $joined);
    }

    public function testANewTableGetsTheOrderOfItsIndexesAndItsCleaningAtOnce(): void
    {
        $adapter = $this->queryAdapter();
        $adapter->method('query')->willReturn($this->createMock(\Zend_Db_Statement_Interface::class));
        $this->tableTuning->expects($this->once())->method('apply')->with($this->pdo, 'customer_grid_flat');

        $table = $this->createMock(Table::class);
        $table->method('getName')->willReturn('customer_grid_flat');
        $table->method('getColumns')->willReturn([
            [
                'COLUMN_NAME' => 'entity_id',
                'TYPE' => Table::TYPE_INTEGER,
                'NULLABLE' => false,
                'PRIMARY' => true,
                'PRIMARY_POSITION' => 1,
            ],
            [
                'COLUMN_NAME' => 'name',
                'TYPE' => Table::TYPE_TEXT,
                'LENGTH' => 255,
                'NULLABLE' => true,
                'PRIMARY' => false,
            ],
        ]);
        $table->method('getIndexes')->willReturn([]);
        $table->method('getForeignKeys')->willReturn([]);
        $adapter->createTable($table);
    }

    public function testRenameTablesBatchRequiresPairs(): void
    {
        $this->expectException(\Zend_Db_Exception::class);
        $this->adapter()->renameTablesBatch([]);
    }

    public function testInsertOnDuplicateUsesConflictTarget(): void
    {
        $adapter = $this->adapter(onlyMethods: ['query', 'fetchAll', 'describeTable']);
        $adapter->method('describeTable')->willReturn([]);
        $adapter->method('fetchAll')->willReturn([
            ['key_name' => 't_pkey', 'index_type' => 'primary', 'is_constraint' => 0, 'column_name' => 'entity_id'],
        ]);
        $stmt = $this->createMock(\Zend_Db_Statement_Interface::class);
        $stmt->method('rowCount')->willReturn(1);
        $adapter->expects($this->once())
            ->method('query')
            ->with(
                $this->logicalAnd(
                    $this->stringContains('INSERT INTO "t"'),
                    $this->stringContains('ON CONFLICT'),
                    $this->stringContains('DO UPDATE SET')
                ),
                [1, 'sku']
            )
            ->willReturn($stmt);
        $this->assertSame(1, $adapter->insertOnDuplicate('t', ['entity_id' => 1, 'sku' => 'sku'], ['sku']));
    }

    public function testRowsWithAnotherKeyOrderKeepTheirColumns(): void
    {
        $adapter = $this->adapter(onlyMethods: ['query', 'fetchAll', 'describeTable']);
        $adapter->method('describeTable')->willReturn([]);
        $adapter->method('fetchAll')->willReturn([
            ['key_name' => 't_pkey', 'index_type' => 'primary', 'is_constraint' => 0, 'column_name' => 'id'],
        ]);
        $values = [];
        $adapter->method('query')->willReturnCallback(function ($sql, $bind = []) use (&$values) {
            $values[] = array_values($bind);
            return $this->createMock(\Zend_Db_Statement_Interface::class);
        });
        $adapter->insertOnDuplicate('t', [['id' => 1, 'path' => 'a'], ['path' => 'b', 'id' => 2]], ['path']);
        $this->assertSame([[1, 'a', 2, 'b']], $values);

        $this->expectException(\Zend_Db_Exception::class);
        $adapter->insertOnDuplicate('t', [['id' => 1, 'path' => 'a'], ['id' => 2]], ['path']);
    }

    public function testBindsOfASelectAreSent(): void
    {
        $adapter = $this->adapter(onlyMethods: ['prepare']);
        $statement = $this->createStub(\Zend_Db_Statement_Interface::class);
        $statement->method('execute')->willReturnCallback(function ($bind) {
            $this->assertSame([':id' => 1], $bind);
            return true;
        });
        $adapter->expects($this->once())->method('prepare')->willReturn($statement);
        $select = $this->createStub(Select::class);
        $select->method('__toString')->willReturn('SELECT 1 WHERE 1 = :id');
        $select->method('getBind')->willReturn(['id' => 1]);
        $adapter->query($select);
    }

    public function testInsertWithoutValuesUsesDefaults(): void
    {
        $adapter = $this->adapter(onlyMethods: ['query', 'describeTable']);
        $adapter->method('describeTable')->willReturn([]);
        $statement = $this->createMock(\Zend_Db_Statement_Interface::class);
        $statement->method('rowCount')->willReturn(1);
        $adapter->expects($this->once())->method('query')
            ->with('INSERT INTO "sequence_order_1" DEFAULT VALUES')->willReturn($statement);
        $this->assertSame(1, $adapter->insert('sequence_order_1', []));
    }

    public function testTransactionsNestOnSinglePdoBegin(): void
    {
        $this->pdo->expects($this->once())->method('beginTransaction');
        $this->pdo->expects($this->once())->method('commit');
        $adapter = $this->adapter();
        $adapter->beginTransaction();
        $adapter->beginTransaction();
        $this->assertSame(2, $adapter->getTransactionLevel());
        $adapter->commit();
        $adapter->commit();
        $this->assertSame(0, $adapter->getTransactionLevel());
    }

    public function testNestedRollbackBlocksCommit(): void
    {
        $adapter = $this->adapter();
        $adapter->beginTransaction();
        $adapter->beginTransaction();
        $adapter->rollBack();
        $this->expectException(\Exception::class);
        $adapter->commit();
    }

    public function testQueryMapsDuplicateAndKeepsTheTransaction(): void
    {
        $pdoException = new \PDOException('duplicate');
        $pdoException->errorInfo = ['23505', 0, 'duplicate'];
        $this->pdo->expects($this->once())->method('exec')->with('ROLLBACK AND CHAIN')->willReturn(0);
        $this->pdo->method('prepare')->willThrowException($pdoException);
        $this->sqlLogger->expects($this->once())->method('debug');

        $adapter = $this->adapter();
        $adapter->beginTransaction();
        $this->expectException(DuplicateException::class);
        $adapter->query('INSERT INTO t VALUES (1)');
    }

    public function testQueryRewritesShowTables(): void
    {
        $stmt = $this->createMock(\PDOStatement::class);
        $stmt->method('execute')->willReturn(true);
        $this->pdo->expects($this->once())
            ->method('prepare')
            ->with("SELECT tablename FROM pg_tables WHERE schemaname = 'public'")
            ->willReturn($stmt);

        $this->assertNotNull($this->adapter()->multiQuery('SHOW TABLES'));
    }

    public function testLastInsertIdFallsBackToLastval(): void
    {
        $stmt = $this->createMock(\PDOStatement::class);
        $stmt->method('fetchColumn')->willReturn('9');
        $this->pdo = $this->createMock(\PDO::class);
        $this->pdo->method('query')->willReturn($stmt);
        $this->pdo->method('exec')->willReturn(0);
        $this->assertSame('9', $this->adapter()->lastInsertId());
    }

    public function testSeveralRowsAreInsertedByOneStatementAndTheFirstIdIsRemembered(): void
    {
        $statement = $this->createMock(\Morozov\PgCompat\DB\Statement\Postgres::class);
        $statement->method('fetchColumn')->willReturn(7);
        $statement->method('rowCount')->willReturn(2);
        $adapter = $this->adapter(onlyMethods: ['query', 'describeTable']);
        $adapter->method('describeTable')->willReturn(['id' => ['COLUMN_NAME' => 'id', 'IDENTITY' => true]]);
        $adapter->expects($this->once())->method('query')
            ->with('INSERT INTO "t" ("name") VALUES (?), (?) RETURNING "id"', ['a', 'b'])
            ->willReturn($statement);

        $this->assertSame(2, $adapter->insertMultiple('t', [['id' => null, 'name' => 'a'], ['id' => null, 'name' => 'b']]));
        $this->assertSame('7', $adapter->lastInsertId('t'));
    }

    public function testIdsGivenInTheRowsAreKept(): void
    {
        $statement = $this->createMock(\Morozov\PgCompat\DB\Statement\Postgres::class);
        $statement->method('rowCount')->willReturn(2);
        $adapter = $this->adapter(onlyMethods: ['query', 'describeTable']);
        $adapter->method('describeTable')->willReturn(['id' => ['COLUMN_NAME' => 'id', 'IDENTITY' => true]]);
        $adapter->expects($this->once())->method('query')
            ->with('INSERT INTO "t" ("id","name") VALUES (?, ?), (DEFAULT, ?)', [5, 'a', 'b'])
            ->willReturn($statement);

        $this->assertSame(2, $adapter->insertMultiple('t', [['id' => 5, 'name' => 'a'], ['id' => null, 'name' => 'b']]));
    }

    public function testRowWithoutOneOfTheColumnsIsRejected(): void
    {
        $adapter = $this->adapter(onlyMethods: ['query', 'describeTable']);
        $adapter->method('describeTable')->willReturn([]);
        $adapter->expects($this->never())->method('query');
        $this->expectException(\Zend_Db_Exception::class);
        $adapter->insertMultiple('t', [['a' => 1, 'b' => 2], ['a' => 1]]);
    }

    public function testOnlyListsDeclaredAsIntegersAreChanged(): void
    {
        $adapter = $this->adapter();
        $ids = range(1, 1000);
        $this->assertSame(
            '(e.entity_id >= 1 AND e.entity_id <= 1000)',
            $adapter->quoteInto('e.entity_id IN (?)', $ids, \Zend_Db::INT_TYPE)
        );
        $this->assertStringStartsWith("sku IN ('1', '2', '3'", $adapter->quoteInto('sku IN (?)', $ids));
    }

    public function testGetTablesAndChecksumAndStatus(): void
    {
        $adapter = $this->queryAdapter();
        $adapter->method('fetchCol')->willReturn(['catalog_product_entity']);
        $adapter->method('getAutoIncrementField')->willReturn('entity_id');
        $adapter->method('fetchOne')->willReturnOnConsecutiveCalls(
            'catalog_product_entity_entity_id_seq',
            'abc'
        );
        $adapter->method('fetchRow')->willReturn(['last_value' => 4, 'is_called' => true]);
        $this->assertSame(['catalog_product_entity'], $adapter->getTables('catalog%'));
        $status = $adapter->showTableStatus('catalog_product_entity');
        $this->assertSame('5', $status['Auto_increment']);
        $this->assertSame(['t' => 'abc'], $adapter->getTablesChecksum('t'));
    }

    public function testAddColumnSkipsWhenPresent(): void
    {
        $adapter = $this->adapter(onlyMethods: ['query', 'fetchAll']);
        $adapter->method('fetchAll')->willReturn([$this->catalogColumnRow()]);
        $adapter->expects($this->never())->method('query');
        $this->assertTrue($adapter->addColumn('t', 'sku', ['TYPE' => Table::TYPE_TEXT, 'COMMENT' => 'sku']));
    }

    public function testChangeColumnMissingThrows(): void
    {
        $adapter = $this->adapter(onlyMethods: ['query', 'fetchAll']);
        $adapter->method('fetchAll')->willReturn([]);
        $this->expectException(\Zend_Db_Exception::class);
        $adapter->changeColumn('t', 'old', 'new', ['TYPE' => Table::TYPE_TEXT]);
    }

    public function testDropTriggerRequiresName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->adapter()->dropTrigger('');
    }

    public function testOrderRand(): void
    {
        $select = $this->createMock(Select::class);
        $select->expects($this->once())->method('order')->with($this->callback(
            static fn ($expr) => (string) $expr === 'RANDOM()'
        ));
        $adapter = $this->adapter();
        $this->assertSame($adapter, $adapter->orderRand($select));
    }

    public function testAddFulltextIndexCreatesTextSearchIndex(): void
    {
        $adapter = $this->adapter(onlyMethods: ['query', 'fetchAll']);
        $adapter->method('fetchAll')->willReturn([$this->catalogColumnRow()]);
        $queries = [];
        $adapter->method('query')->willReturnCallback(function (string $sql) use (&$queries) {
            $queries[] = $sql;
        });
        $this->assertSame($adapter, $adapter->addIndex('t', 'ft', ['sku'], AdapterInterface::INDEX_TYPE_FULLTEXT));
        $this->assertContains(
            'CREATE INDEX IF NOT EXISTS "ft" ON "t" USING gin (("sku"::text) gin_trgm_ops) WITH (gin_pending_list_limit = 1024)',
            $queries
        );
    }

    /**
     * @param string[] $onlyMethods
     */
    private function adapter(?SelectFactory $selectFactory = null, array $onlyMethods = []): Postgres
    {
        $names = new NameResolver();
        $types = new TypeMapper();
        $columns = new ColumnDefinitionBuilder($types);
        $upsert = new UpsertBuilder();
        $args = [
            new StringUtils(),
            $this->createMock(LoggerInterface::class),
            $selectFactory ?? $this->createMock(SelectFactory::class),
            new ConnectionFactory(),
            new ExceptionMapper(),
            new IdentitySynchronizer(),
            new BindCoercer(),
            new SchemaIntrospector($types, $names),
            $columns,
            $upsert,
            $names,
            $types,
            $this->sqlLogger,
            new QueryRewriter($upsert, new MysqlSyntax()),
            new SqlExpressions(new DateTime(), new EmptyIdCondition()),
            $this->bootstrap,
            new DdlCache(new Json()),
            new TableSql($columns, new IndexDefinitionBuilder($names), $names),
            $this->tableTuning,
            new ListTables(['_grid']),
            new SelectWriteSql(),
            new \Morozov\PgCompat\DB\Connection\RepeatedRows(),
            new \Morozov\PgCompat\DB\Connection\NumberComparison(),
            new \Morozov\PgCompat\DB\Connection\MixedCaseAliases(),
            new \Morozov\PgCompat\DB\Connection\NonStrictInsert(),
            new \Morozov\PgCompat\DB\Connection\RejectedSyntax(),
            new \Morozov\PgCompat\DB\Connection\OtherUniqueKey(),
            new \Morozov\PgCompat\DB\Dialect\LongIdList(),
            new \Morozov\PgCompat\DB\Connection\StatementGuard(),
            new \Morozov\PgCompat\DB\Connection\PlanCache(),
            ['host' => 'localhost', 'dbname' => 'magento', 'username' => 'magento', 'password' => 'magento'],
        ];
        if ($onlyMethods) {
            /** @var Postgres&MockObject $adapter */
            $adapter = $this->getMockBuilder(Postgres::class)
                ->setConstructorArgs($args)
                ->onlyMethods($onlyMethods)
                ->getMock();
        } else {
            $adapter = new Postgres(...$args);
        }
        $listener = $this->createMock(SchemaListener::class);
        $prop = new \ReflectionProperty(Postgres::class, 'schemaListener');
        $prop->setAccessible(true);
        $prop->setValue($adapter, $listener);
        $connection = new \ReflectionProperty(\Zend_Db_Adapter_Abstract::class, '_connection');
        $connection->setAccessible(true);
        $connection->setValue($adapter, $this->pdo);
        return $adapter;
    }

    /**
     * @return Postgres&MockObject
     */
    private function queryAdapter(): Postgres
    {
        return $this->adapter(onlyMethods: [
            'query',
            'fetchCol',
            'fetchOne',
            'fetchRow',
            'getAutoIncrementField',
        ]);
    }

    /** @return array<string, mixed> */
    private function catalogColumnRow(): array
    {
        return [
            'attnum' => 1,
            'nspname' => 'public',
            'relname' => 't',
            'colname' => 'sku',
            'type' => 'varchar',
            'complete_type' => 'character varying(64)',
            'default_value' => null,
            'notnull' => true,
            'length' => 64,
            'identity' => '',
            'contype' => null,
            'conkey' => null,
        ];
    }

    private function selectMock(string $sql): Select
    {
        $select = $this->createMock(Select::class);
        $select->method('__toString')->willReturn($sql);
        $select->method('assemble')->willReturn($sql);
        $select->method('getBind')->willReturn([]);
        return $select;
    }
}
