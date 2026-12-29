<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Cache\Test\Unit\Backend;

use Magento\Framework\Cache\Backend\Database;
use Magento\Framework\Cache\CacheConstants;
use Magento\Framework\Cache\Exception\CacheException;
use Magento\Framework\DB\Adapter\DeadlockException;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Select;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\DataProvider;

use PHPUnit\Framework\TestCase;

class DatabaseTest extends TestCase
{
    /**
     * @var ObjectManager
     */
    protected $objectManager;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->objectManager = new ObjectManager($this);
    }

    /**
     * @param array $options
     *
     * @return void
     */
     #[DataProvider('initializeWithExceptionDataProvider')]
    public function testInitializeWithException($options): void
    {
        if ($options['adapter']!='' && is_callable($options['adapter'])) {
            $options['adapter'] = $options['adapter']($this);
        }
        $this->expectException(CacheException::class);
        $this->objectManager->getObject(
            Database::class,
            ['options' => $options]
        );
    }

    /**
     * @return array
     */
    public static function initializeWithExceptionDataProvider(): array
    {
        return [
            'empty_adapter' => [
                'options' => [
                    'adapter_callback' => '',
                    'data_table' => 'data_table',
                    'data_table_callback' => 'data_table_callback',
                    'tags_table' => 'tags_table',
                    'tags_table_callback' => 'tags_table_callback',
                    'adapter' => ''
                ]
            ],
            'empty_data_table' => [
                'options' => [
                    'adapter_callback' => '',
                    'data_table' => '',
                    'data_table_callback' => '',
                    'tags_table' => 'tags_table',
                    'tags_table_callback' => 'tags_table_callback',
                    'adapter' => static fn (self $testCase) => $testCase->createMock(Mysql::class)
                ]
            ],
            'empty_tags_table' => [
                'options' => [
                    'adapter_callback' => '',
                    'data_table' => 'data_table',
                    'data_table_callback' => 'data_table_callback',
                    'tags_table' => '',
                    'tags_table_callback' => '',
                    'adapter' => static fn (self $testCase) => $testCase->createMock(Mysql::class)
                ]
            ]
        ];
    }

    /**
     * @param \Closure $options
     * @param bool|string $expected
     *
     * @return void
     */
     #[DataProvider('loadDataProvider')]
    public function testLoad($options, $expected): void
    {
        $options = $options($this);
        /** @var Database $database */
        $database = $this->objectManager->getObject(
            Database::class,
            ['options' => $options]
        );

        $this->assertEquals($expected, $database->load(5));
        $this->assertEquals($expected, $database->load(5, true));
    }

    protected function getMockForMysqlClass()
    {
        $connectionMock = $this->getMockBuilder(Mysql::class)
            ->onlyMethods(['select', 'fetchOne'])
            ->disableOriginalConstructor()
            ->getMock();
        $selectMock = $this->createPartialMock(Select::class, ['where', 'from']);

        $selectMock->expects($this->any())
            ->method('where')->willReturnSelf();

        $selectMock->expects($this->any())
            ->method('from')->willReturnSelf();

        $connectionMock->expects($this->any())
            ->method('select')
            ->willReturn($selectMock);

        $connectionMock->expects($this->any())
            ->method('fetchOne')
            ->willReturn('loaded_value');

        return $connectionMock;
    }

    /**
     * @return array
     */
    public static function loadDataProvider(): array
    {
        $connectionMock = static fn (self $testCase) => $testCase->getMockForMysqlClass();

        return [
            'with_store_data' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithStoreData($connectionMock),
                'expected' => 'loaded_value'

            ],
            'without_store_data' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithoutStoreData(),
                'expected' => false
            ]
        ];
    }

    /**
     * @param Mysql|\Closure $connectionMock
     * @return array
     */
    public function getOptionsWithStoreData($connectionMock): array
    {
        if (is_callable($connectionMock)) {
            $connectionMock = $connectionMock($this);
        }

        return [
            'adapter_callback' => '',
            'data_table' => 'data_table',
            'data_table_callback' => 'data_table_callback',
            'tags_table' => 'tags_table',
            'tags_table_callback' => 'tags_table_callback',
            'store_data' => 'store_data',
            'adapter' => $connectionMock
        ];
    }

    /**
     * @param null|Mysql|MockObject|\Closure $connectionMock
     * @return array
     */
    public function getOptionsWithoutStoreData($connectionMock = null): array
    {
        if (is_callable($connectionMock)) {
            $connectionMock = $connectionMock($this);
        }
        if (null === $connectionMock) {
            $connectionMock = $this->getMockBuilder(Mysql::class)
                ->disableOriginalConstructor()
                ->getMock();
        }

        return [
            'adapter_callback' => '',
            'data_table' => 'data_table',
            'data_table_callback' => 'data_table_callback',
            'tags_table' => 'tags_table',
            'tags_table_callback' => 'tags_table_callback',
            'store_data' => '',
            'adapter' => $connectionMock
        ];
    }

    /**
     * @param array $options
     * @param bool|string $expected
     *
     * @return void
     */
     #[DataProvider('loadDataProvider')]
    public function testTest($options, $expected): void
    {
        $options = $options($this);
        /** @var Database $database */
        $database = $this->objectManager->getObject(
            Database::class,
            ['options' => $options]
        );

        $this->assertEquals($expected, $database->load(5));
        $this->assertEquals($expected, $database->load(5, true));
    }

    /**
     * @param array $options
     * @param bool $expected
     *
     * @return void
     */
     #[DataProvider('saveDataProvider')]
    public function testSave($options, $expected): void
    {
        $options = $options($this);
        /** @var Database $database */
        $database = $this->objectManager->getObject(
            Database::class,
            ['options' => $options]
        );

        $this->assertEquals($expected, $database->save('data', 4));
    }

    /**
     * @return array
     */
    public static function saveDataProvider(): array
    {
        return [
            'major_case_with_store_data' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithStoreData(
                    static fn (self $testCase) => $testCase->getSaveAdapterMock(true)
                ),
                'expected' => true
            ],
            'identical_upsert' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithStoreData(
                    static fn (self $testCase) => $testCase->getSaveAdapterMock(0)
                ),
                'expected' => true
            ],
            'minor_case_with_store_data' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithStoreData(
                    static fn (self $testCase) => $testCase->getSaveAdapterMock(false)
                ),
                'expected' => false
            ],
            'without_store_data' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithoutStoreData(),
                'expected' => true
            ]
        ];
    }

    /**
     * @param bool|int $result
     * @return Mysql|MockObject
     */
    protected function getSaveAdapterMock($result): Mysql
    {
        $connectionMock = $this->getMockBuilder(Mysql::class)
            ->onlyMethods(['quoteIdentifier', 'query', 'beginTransaction', 'commit', 'rollBack', 'select', 'fetchCol'])
            ->disableOriginalConstructor()
            ->getMock();

        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connectionMock->method('select')->willReturn($select);
        $connectionMock->method('fetchCol')->willReturn([]);

        $dbStatementMock = $this->createMock(\Zend_Db_Statement_Interface::class);

        $dbStatementMock->expects($this->any())
            ->method('rowCount')
            ->willReturn($result);

        $connectionMock->expects($this->any())
            ->method('quoteIdentifier')
            ->willReturn('data');

        $connectionMock->expects($this->any())
            ->method('query')
            ->willReturn($dbStatementMock);

        return $connectionMock;
    }

    /**
     * @param array $options
     * @param bool $expected
     *
     * @return void
     */
     #[DataProvider('removeDataProvider')]
    public function testRemove($options, $expected): void
    {
        $options = $options($this);
        /** @var Database $database */
        $database = $this->objectManager->getObject(
            Database::class,
            ['options' => $options]
        );

        $this->assertEquals($expected, $database->remove(3));
    }

    /**
     * Failing to update the index must roll back the data change and release the recursion guard.
     */
    public function testIndexFailureRollsBackAndAllowsRetry(): void
    {
        $connection = $this->createMock(Mysql::class);
        $connection->expects(self::exactly(2))->method('beginTransaction');
        $connection->expects(self::once())->method('rollBack');
        $connection->expects(self::once())->method('commit');
        $fail = true;
        $connection->expects(self::exactly(4))->method('delete')->willReturnCallback(
            static function ($table) use (&$fail) {
                if ($table === 'tags_table' && $fail) {
                    $fail = false;
                    throw new \RuntimeException('Index unavailable');
                }
                return 1;
            }
        );
        $database = new Database($this->getOptionsWithStoreData($connection));
        try {
            $database->remove('record');
            self::fail('Expected a failed index update');
        } catch (\RuntimeException $exception) {
            self::assertSame('Index unavailable', $exception->getMessage());
        }
        self::assertSame(1, $database->remove('record'));
    }

    /**
     * Parallel requests that save and remove entries must not fail each other.
     */
    public function testDeadlockIsRepeated(): void
    {
        $connection = $this->createMock(Mysql::class);
        $connection->method('getTransactionLevel')->willReturn(0);
        $connection->expects(self::exactly(3))->method('beginTransaction');
        $connection->expects(self::exactly(2))->method('rollBack');
        $connection->expects(self::once())->method('commit');
        $attempts = 0;
        $connection->method('delete')->willReturnCallback(static function () use (&$attempts): int {
            if (++$attempts < 3) {
                throw new DeadlockException('Deadlock');
            }
            return 1;
        });

        self::assertSame(1, (new Database($this->getOptionsWithStoreData($connection)))->remove('record'));
    }

    /**
     * The deadlock has rolled back the changes of the caller too. Repeating only the cache change would hide that.
     */
    public function testDeadlockInsideAnotherTransactionIsReported(): void
    {
        $connection = $this->createMock(Mysql::class);
        $connection->method('getTransactionLevel')->willReturn(1);
        $connection->expects(self::once())->method('beginTransaction');
        $connection->expects(self::once())->method('rollBack');
        $connection->method('delete')->willThrowException(new DeadlockException('Deadlock'));

        $this->expectException(DeadlockException::class);
        (new Database($this->getOptionsWithStoreData($connection)))->remove('record');
    }

    protected function getMockForMysqlClassTwo()
    {
        $connectionMock = $this->getMockBuilder(Mysql::class)
            ->onlyMethods(['delete', 'beginTransaction', 'commit'])
            ->disableOriginalConstructor()
            ->getMock();

        $connectionMock->expects($this->any())
            ->method('delete')
            ->willReturn(true);
        return $connectionMock;
    }

    /**
     * @return array
     */
    public static function removeDataProvider(): array
    {
        $connectionMock = static fn (self $testCase) => $testCase->getMockForMysqlClassTwo();

        return [
            'with_store_data' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithStoreData($connectionMock),
                'expected' => true

            ],
            'without_store_data' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithoutStoreData(),
                'expected' => false
            ]
        ];
    }

    /**
     * @param array $options
     * @param string $mode
     * @param bool $expected
     *
     * @return void
     */
     #[DataProvider('cleanDataProvider')]
    public function testClean($options, $mode, $expected): void
    {
        $options = $options($this);
        /** @var Database $database */
        $database = $this->objectManager->getObject(
            Database::class,
            ['options' => $options]
        );

        $this->assertEquals($expected, $database->clean($mode));
    }

    protected function getMockForMysqlClassThree()
    {
        $connectionMock = $this->getMockBuilder(Mysql::class)
            ->onlyMethods(['query', 'delete', 'select', 'fetchCol', 'beginTransaction', 'commit'])
            ->disableOriginalConstructor()
            ->getMock();

        $connectionMock->expects($this->any())
            ->method('query')
            ->willReturn(false);

        $connectionMock->expects($this->any())
            ->method('delete')
            ->willReturn(true);

        $select = $this->createStub(Select::class);
        foreach (['from', 'where', 'limit'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $connectionMock->method('select')->willReturn($select);
        $connectionMock->method('fetchCol')->willReturn(['expired']);

        return $connectionMock;
    }
    /**
     * @return array
     */
    public static function cleanDataProvider(): array
    {
        $connectionMock = static fn (self $testCase) => $testCase->getMockForMysqlClassThree();

        return [
            'mode_all_with_store_data' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithStoreData($connectionMock),
                'mode' => CacheConstants::CLEANING_MODE_ALL,
                'expected' => false

            ],
            'mode_all_without_store_data' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithoutStoreData($connectionMock),
                'mode' => CacheConstants::CLEANING_MODE_ALL,
                'expected' => false
            ],
            'mode_old_with_store_data' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithStoreData($connectionMock),
                'mode' => CacheConstants::CLEANING_MODE_OLD,
                'expected' => true

            ],
            'mode_old_without_store_data' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithoutStoreData($connectionMock),
                'mode' => CacheConstants::CLEANING_MODE_OLD,
                'expected' => true
            ],
            'mode_matching_tag_without_store_data' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithoutStoreData($connectionMock),
                'mode' => CacheConstants::CLEANING_MODE_MATCHING_TAG,
                'expected' => true
            ],
            'mode_not_matching_tag_without_store_data' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithoutStoreData($connectionMock),
                'mode' => CacheConstants::CLEANING_MODE_NOT_MATCHING_TAG,
                'expected' => true
            ],
            'mode_matching_any_tag_without_store_data' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithoutStoreData($connectionMock),
                'mode' => CacheConstants::CLEANING_MODE_MATCHING_ANY_TAG,
                'expected' => true
            ]
        ];
    }

    /**
     * An entry saved between the two statements must not lose its tag rows. No tag clean could find it afterwards.
     */
    public function testCleanAllEmptiesTheIndexFirst(): void
    {
        $queries = [];
        $connection = $this->createStub(Mysql::class);
        $connection->method('query')->willReturnCallback(static function (string $query) use (&$queries): bool {
            $queries[] = $query;
            return true;
        });

        self::assertTrue((new Database($this->getOptionsWithStoreData($connection)))->clean());
        self::assertSame(['TRUNCATE TABLE tags_table', 'TRUNCATE TABLE data_table'], $queries);
    }

    /**
     * Expired entries are removed in short transactions, together with their tag rows.
     */
    public function testCleanOldRemovesDataAndTagsInBatches(): void
    {
        $batches = [array_map(strval(...), range(1, 500)), ['501']];
        $deleted = [];
        $select = $this->createStub(Select::class);
        foreach (['from', 'where', 'limit'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $connection = $this->createMock(Mysql::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchCol')->willReturnOnConsecutiveCalls(...$batches);
        $connection->expects($this->exactly(2))->method('beginTransaction');
        $connection->expects($this->exactly(2))->method('commit');
        $connection->method('delete')->willReturnCallback(
            static function (string $table, array $where) use (&$deleted): int {
                $deleted[$table][] = reset($where);
                return count(reset($where));
            }
        );

        $database = new Database($this->getOptionsWithStoreData($connection));

        self::assertTrue($database->clean(CacheConstants::CLEANING_MODE_OLD));
        self::assertSame(['data_table' => $batches, 'tags_table' => $batches], $deleted);
    }

    /**
     * @return void
     */
    public function testCleanException(): void
    {
        $this->expectException(CacheException::class);
        /** @var Database $database */
        $database = $this->objectManager->getObject(
            Database::class,
            ['options' => $this->getOptionsWithoutStoreData()]
        );

        $database->clean('my_unique_mode');
    }

    /**
     * @param \Closure $options
     * @param array $expected
     *
     * @return void
     */
     #[DataProvider('getIdsDataProvider')]
    public function testGetIds($options, $expected): void
    {
        $options = $options($this);
        /** @var Database $database */
        $database = $this->objectManager->getObject(
            Database::class,
            ['options' => $options]
        );

        $this->assertEquals($expected, $database->getIds());
    }

    protected function getMockForMysqlClassFour()
    {
        $connectionMock = $this->getMockBuilder(Mysql::class)
            ->onlyMethods(['select', 'fetchCol'])
            ->disableOriginalConstructor()
            ->getMock();

        $selectMock = $this->createPartialMock(Select::class, ['from']);

        $selectMock->expects($this->any())
            ->method('from')->willReturnSelf();

        $connectionMock->expects($this->any())
            ->method('select')
            ->willReturn($selectMock);

        $connectionMock->expects($this->any())
            ->method('fetchCol')
            ->willReturn(['value_one', 'value_two']);
        return $connectionMock;
    }

    /**
     * @return array
     */
    public static function getIdsDataProvider(): array
    {
        $connectionMock = static fn (self $testCase) => $testCase->getMockForMysqlClassFour();
        return [
            'with_store_data' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithStoreData($connectionMock),
                'expected' => ['value_one', 'value_two']
            ],
            'without_store_data' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithoutStoreData(),
                'expected' => []
            ]
        ];
    }

    /**
     * @return void
     */
    public function testGetTags(): void
    {
        $connectionMock = $this->getMockBuilder(Mysql::class)
            ->onlyMethods(['select', 'fetchCol'])
            ->disableOriginalConstructor()
            ->getMock();

        $selectMock = $this->createPartialMock(Select::class, ['from', 'distinct']);

        $selectMock->expects($this->any())
            ->method('from')->willReturnSelf();

        $selectMock->expects($this->any())
            ->method('distinct')->willReturnSelf();

        $connectionMock->expects($this->any())
            ->method('select')
            ->willReturn($selectMock);

        $connectionMock->expects($this->any())
            ->method('fetchCol')
            ->willReturn(['value_one', 'value_two']);

        /** @var Database $database */
        $database = $this->objectManager->getObject(
            Database::class,
            ['options' => $this->getOptionsWithStoreData($connectionMock)]
        );

        $this->assertEquals(['value_one', 'value_two'], $database->getIds());
    }

    /**
     * @return void
     */
    public function testGetIdsMatchingTags(): void
    {
        $connectionMock = $this->getMockBuilder(Mysql::class)
            ->onlyMethods(['select', 'fetchCol', 'quoteInto'])
            ->disableOriginalConstructor()
            ->getMock();

        $selectMock = $this->createPartialMock(
            Select::class,
            ['from', 'where', 'join']
        );

        $selectMock->expects($this->once())
            ->method('from')->willReturnSelf();

        $selectMock->expects($this->once())
            ->method('where')->willReturnSelf();

        // Two of the three tags are different.
        $selectMock->expects($this->once())
            ->method('join')->willReturnSelf();

        $connectionMock->expects($this->any())
            ->method('select')
            ->willReturn($selectMock);

        $connectionMock->expects($this->any())
            ->method('fetchCol')
            ->willReturn(['value_one', 'value_two']);

        /** @var Database $database */
        $database = $this->objectManager->getObject(
            Database::class,
            ['options' => $this->getOptionsWithStoreData($connectionMock)]
        );

        $this->assertEquals(['value_one', 'value_two'], $database->getIdsMatchingTags(['one', 'two', 'two']));
        $this->assertSame([], $database->getIdsMatchingTags());
    }

    /**
     * @return void
     */
    public function testGetIdsNotMatchingTags(): void
    {
        $connectionMock = $this->getMockBuilder(Mysql::class)
            ->onlyMethods(['select', 'fetchCol'])
            ->disableOriginalConstructor()
            ->getMock();

        $selectMock = $this->createPartialMock(
            Select::class,
            ['from', 'distinct', 'where', 'group', 'having']
        );

        $selectMock->expects($this->any())
            ->method('from')->willReturnSelf();

        $selectMock->expects($this->any())
            ->method('distinct')->willReturnSelf();

        $selectMock->expects($this->any())
            ->method('where')->willReturnSelf();

        $selectMock->expects($this->any())
            ->method('group')->willReturnSelf();

        $selectMock->expects($this->any())
            ->method('having')->willReturnSelf();

        $connectionMock->expects($this->any())
            ->method('select')
            ->willReturn($selectMock);

        $connectionMock
            ->method('fetchCol')
            ->willReturnOnConsecutiveCalls(['some_value_one'], ['some_value_two']);

        /** @var Database $database */
        $database = $this->objectManager->getObject(
            Database::class,
            ['options' => $this->getOptionsWithStoreData($connectionMock)]
        );

        $this->assertEquals(['some_value_one'], $database->getIdsNotMatchingTags());
    }

    /**
     * @return void
     */
    public function testGetIdsMatchingAnyTags(): void
    {
        $connectionMock = $this->getMockBuilder(Mysql::class)
            ->onlyMethods(['select', 'fetchCol'])
            ->disableOriginalConstructor()
            ->getMock();

        $selectMock = $this->createPartialMock(Select::class, ['from', 'distinct']);

        $selectMock->expects($this->any())
            ->method('from')->willReturnSelf();

        $selectMock->expects($this->any())
            ->method('distinct')->willReturnSelf();

        $connectionMock->expects($this->any())
            ->method('select')
            ->willReturn($selectMock);

        $connectionMock->expects($this->any())
            ->method('fetchCol')
            ->willReturn(['some_value_one', 'some_value_two']);

        /** @var Database $database */
        $database = $this->objectManager->getObject(
            Database::class,
            ['options' => $this->getOptionsWithStoreData($connectionMock)]
        );

        $this->assertEquals(['some_value_one', 'some_value_two'], $database->getIds());
    }

    /**
     * @return void
     */
    public function testGetMetadatas(): void
    {
        $connectionMock = $this->getMockBuilder(Mysql::class)
            ->onlyMethods(['select', 'fetchCol', 'fetchRow'])
            ->disableOriginalConstructor()
            ->getMock();

        $selectMock = $this->createPartialMock(Select::class, ['from', 'where']);

        $selectMock->expects($this->any())
            ->method('from')->willReturnSelf();

        $selectMock->expects($this->any())
            ->method('where')->willReturnSelf();

        $connectionMock->expects($this->any())
            ->method('select')
            ->willReturn($selectMock);

        $connectionMock->expects($this->any())
            ->method('fetchCol')
            ->willReturn(['some_value_one', 'some_value_two']);

        $connectionMock->expects($this->any())
            ->method('fetchRow')
            ->willReturn(['expire_time' => '3', 'update_time' => 2]);

        /** @var Database $database */
        $database = $this->objectManager->getObject(
            Database::class,
            ['options' => $this->getOptionsWithStoreData($connectionMock)]
        );

        $this->assertEquals(
            [
                'expire' => 3,
                'mtime' => 2,
                'tags' => ['some_value_one', 'some_value_two']
            ],
            $database->getMetadatas(5)
        );
    }

    /**
     * @param array $options
     * @param bool $expected
     *
     * @return void
     */
     #[DataProvider('touchDataProvider')]
    public function testTouch($options, $expected): void
    {
        $options = $options($this);
        /** @var Database $database */
        $database = $this->objectManager->getObject(
            Database::class,
            ['options' => $options]
        );

        $this->assertEquals($expected, $database->touch(2, 100));
    }

    protected function getMockForMysqlClassFive()
    {
        $connectionMock = $this->getMockBuilder(Mysql::class)
            ->onlyMethods(['update'])
            ->disableOriginalConstructor()
            ->getMock();

        $connectionMock->expects($this->any())
            ->method('update')
            ->willReturn(false);

        return $connectionMock;
    }

    /**
     * @return array
     */
    public static function touchDataProvider(): array
    {
        $connectionMock = static fn (self $testCase) => $testCase->getMockForMysqlClassFive();

        return [
            'with_store_data' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithStoreData($connectionMock),
                'expected' => false

            ],
            'without_store_data' => [
                'options' => static fn (self $testCase) => $testCase->getOptionsWithoutStoreData(),
                'expected' => true
            ]
        ];
    }
}
