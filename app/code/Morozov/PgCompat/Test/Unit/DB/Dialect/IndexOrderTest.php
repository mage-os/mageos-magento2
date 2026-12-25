<?php
declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\DB\Dialect;

use Morozov\PgCompat\DB\Dialect\IndexOrder;
use Morozov\PgCompat\DB\Dialect\ListTables;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IndexOrderTest extends TestCase
{
    public function testAnIndexThatDiffersIsBuiltAnewUnderItsName(): void
    {
        $executed = [];
        $connection = $this->connection(
            [
                $this->index('"sales_order_CREATED_AT"', 'sales_order', [
                    ['store_id', true, true, false],
                    ['created_at', true, false, false],
                ]),
                ['is_unique' => 't', 'condition' => '(store_id > 0)']
                    + $this->index('some_unique', '"Some"', [['code', true, false, false]]),
            ],
            $executed
        );

        $this->assertSame(2, $this->indexOrder()->align($connection));
        $this->assertSame(
            [
                'CREATE INDEX "pgcompat_index_order" ON sales_order USING btree (store_id, created_at NULLS FIRST);'
                . ' DROP INDEX "sales_order_CREATED_AT";'
                . ' ALTER INDEX "pgcompat_index_order" RENAME TO "sales_order_CREATED_AT"',
                'CREATE UNIQUE INDEX "pgcompat_index_order" ON "Some" USING btree (code NULLS FIRST) WHERE (store_id > 0);'
                . ' DROP INDEX some_unique; ALTER INDEX "pgcompat_index_order" RENAME TO some_unique',
            ],
            $executed
        );
    }

    public function testAUniqueKeyBecomesAUniqueIndexOfTheSameName(): void
    {
        $executed = [];
        $connection = $this->connection(
            [
                ['is_unique' => true, 'constraint_name' => '"orders_INCREMENT_ID_STORE_ID"']
                    + $this->index('"orders_INCREMENT_ID_STORE_ID"', 'orders', [
                        ['increment_id', true, false, false],
                        ['store_id', true, true, false],
                    ]),
            ],
            $executed
        );

        $this->assertSame(1, $this->indexOrder()->align($connection));
        $this->assertSame(
            [
                'CREATE UNIQUE INDEX "pgcompat_index_order" ON orders USING btree (increment_id NULLS FIRST, store_id);'
                . ' ALTER TABLE orders DROP CONSTRAINT "orders_INCREMENT_ID_STORE_ID";'
                . ' ALTER INDEX "pgcompat_index_order" RENAME TO "orders_INCREMENT_ID_STORE_ID"',
            ],
            $executed
        );
    }

    /**
     * @param array<int, array<int, string|bool>> $columns Name, may be empty, is a whole number, keeps empty first
     */
    #[DataProvider('indexesInOrder')]
    public function testAnIndexInOrderIsLeftAlone(array $columns): void
    {
        $executed = [];
        $connection = $this->connection([$this->index('i', 't', $columns)], $executed);

        $this->assertSame(0, $this->indexOrder()->align($connection));
        $this->assertSame([], $executed);
    }

    public static function indexesInOrder(): array
    {
        return [
            'cannot be empty' => [[['code', false, false, false]]],
            'whole number' => [[['customer_id', true, true, false]]],
            'keeps empty values first already' => [[['created_at', true, false, true], ['code', false, false, false]]],
        ];
    }

    public function testAColumnThatMayNoLongerBeEmptyGetsTheOrderOfPostgresBack(): void
    {
        $executed = [];
        $connection = $this->connection([$this->index('i', 't', [['created_at', false, false, true]])], $executed);

        $this->assertSame(1, $this->indexOrder()->align($connection));
        $this->assertStringContainsString('USING btree (created_at);', $executed[0]);
    }

    public function testOneTableCanBeAskedFor(): void
    {
        $executed = [];
        $connection = $this->connection(
            [$this->index('"customer_CREATED_AT"', 'customer', [['created_at', true, false, false]])],
            $executed,
            'customer'
        );

        $this->assertSame(1, $this->indexOrder()->align($connection, 'customer'));
        $this->assertCount(1, $executed);
    }

    /**
     * The module adds the key to every order; an index that ends with it gives equal rows without sorting them.
     */
    public function testAnIndexOfAListTableEndsWithThePrimaryKey(): void
    {
        $executed = [];
        $connection = $this->connection(
            [
                $this->index('"sales_order_grid_STATUS"', 'sales_order_grid', [['status', true, false, true]]),
                $this->index('"sales_order_grid_STORE_ID"', '"Pre_sales_order_grid"', [['store_id', true, true, false]]),
                ['key' => '["website_id","entity_id"]']
                    + $this->index('grid_flat_name', 'customer_grid_flat', [['name', false, false, false]]),
            ],
            $executed
        );

        $this->assertSame(3, $this->indexOrder()->align($connection));
        $this->assertSame(
            [
                'CREATE INDEX "pgcompat_index_order" ON sales_order_grid USING btree (status NULLS FIRST, entity_id);'
                . ' DROP INDEX "sales_order_grid_STATUS";'
                . ' ALTER INDEX "pgcompat_index_order" RENAME TO "sales_order_grid_STATUS";'
                . ' COMMENT ON INDEX "sales_order_grid_STATUS" IS'
                . " 'PostGento: ends with 1 of the primary key, for sorted lists'",
                'CREATE INDEX "pgcompat_index_order" ON "Pre_sales_order_grid" USING btree'
                . ' (store_id NULLS FIRST, entity_id); DROP INDEX "sales_order_grid_STORE_ID";'
                . ' ALTER INDEX "pgcompat_index_order" RENAME TO "sales_order_grid_STORE_ID";'
                . ' COMMENT ON INDEX "sales_order_grid_STORE_ID" IS'
                . " 'PostGento: ends with 1 of the primary key, for sorted lists'",
                'CREATE INDEX "pgcompat_index_order" ON customer_grid_flat USING btree (name, website_id, entity_id);'
                . ' DROP INDEX grid_flat_name; ALTER INDEX "pgcompat_index_order" RENAME TO grid_flat_name;'
                . " COMMENT ON INDEX grid_flat_name IS 'PostGento: ends with 2 of the primary key, for sorted lists'",
            ],
            $executed
        );
    }

    /**
     * @param array<string, mixed> $index
     */
    #[DataProvider('listIndexesInOrder')]
    public function testAnIndexOfAListTableInOrderIsLeftAlone(array $index): void
    {
        $executed = [];
        $connection = $this->connection(
            [$index + $this->index('i', 'sales_order_grid', [['status', true, false, true], ['entity_id', false, true, false]])],
            $executed
        );

        $this->assertSame(0, $this->indexOrder()->align($connection));
    }

    public static function listIndexesInOrder(): array
    {
        return [
            'the key was added before' => [['added' => 1]],
            'the key is a column of the index itself' => [['added' => 0]],
            'a unique index gets no key' => [[
                'is_unique' => true,
                'columns' => json_encode([['increment_id', true, false, true], ['store_id', true, true, true]]),
            ]],
            'a table without a key' => [['key' => null, 'columns' => json_encode([['status', true, false, true]])]],
        ];
    }

    public function testTheKeyIsTakenAwayWhenTheTableIsNoLongerAList(): void
    {
        $executed = [];
        $index = ['added' => 1]
            + $this->index('i', 'sales_order', [['status', true, false, true], ['entity_id', false, true, false]]);

        $this->assertSame(1, $this->indexOrder()->align($this->connection([$index], $executed)));
        $this->assertSame(
            ['CREATE INDEX "pgcompat_index_order" ON sales_order USING btree (status NULLS FIRST); DROP INDEX i;'
                . ' ALTER INDEX "pgcompat_index_order" RENAME TO i'],
            $executed
        );
    }

    private function index(string $name, string $table, array $columns): array
    {
        return [
            'name' => $name,
            'table_name' => $table,
            'bare_table_name' => trim($table, '"'),
            'is_unique' => false,
            'constraint_name' => null,
            'added' => 0,
            'key' => '["entity_id"]',
            'columns' => json_encode($columns),
            'condition' => null,
        ];
    }

    private function indexOrder(): IndexOrder
    {
        return new IndexOrder(new ListTables(['_grid', '_grid_flat']));
    }

    private function connection(array $indexes, array &$executed, ?string $table = null): \PDO
    {
        $statement = $this->createMock(\PDOStatement::class);
        $statement->expects($this->once())->method('execute')->with([$table])->willReturn(true);
        $statement->method('fetchAll')->willReturn($indexes);
        $connection = $this->createMock(\PDO::class);
        $connection->method('prepare')->with($this->stringContains('t.relname = COALESCE(?, t.relname)'))
            ->willReturn($statement);
        $connection->method('exec')->willReturnCallback(function (string $sql) use (&$executed): int {
            $executed[] = $sql;
            return 0;
        });
        return $connection;
    }
}
