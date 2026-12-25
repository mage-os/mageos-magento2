<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\DB\Dialect;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Morozov\PgCompat\DB\Dialect\UpsertBuilder;
use PHPUnit\Framework\TestCase;

class UpsertBuilderTest extends TestCase
{
    /**
     * @var UpsertBuilder
     */
    private UpsertBuilder $builder;

    protected function setUp(): void
    {
        $this->builder = new UpsertBuilder();
    }

    public function testOnConflictClauseWithNoTargetIsEmpty(): void
    {
        $this->assertSame('', $this->builder->onConflictClause([], ['col']));
    }

    public function testOnConflictClauseWithNoUpdateColumnsDoesNothing(): void
    {
        $this->assertSame(
            ' ON CONFLICT DO NOTHING',
            $this->builder->onConflictClause(['sku'], [])
        );
    }

    public function testOnConflictClauseUpdatesGivenColumnsFromExcluded(): void
    {
        $this->assertSame(
            ' ON CONFLICT ("sku") DO UPDATE SET "name" = EXCLUDED."name", "price" = EXCLUDED."price"',
            $this->builder->onConflictClause(['sku'], ['name', 'price'])
        );
    }

    public function testOnConflictClauseWithCompositeTarget(): void
    {
        $result = $this->builder->onConflictClause(['store_id', 'product_id'], ['qty']);
        $this->assertSame(
            ' ON CONFLICT ("store_id", "product_id") DO UPDATE SET "qty" = EXCLUDED."qty"',
            $result
        );
    }

    public function testConflictTargetPrefersUniqueIndexOverPrimary(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('getIndexList')->willReturn([
            'PRIMARY' => ['INDEX_TYPE' => 'primary', 'COLUMNS_LIST' => ['entity_id']],
            'UNQ_SKU' => ['INDEX_TYPE' => 'unique', 'COLUMNS_LIST' => ['sku']],
        ]);

        $result = $this->builder->conflictTarget($adapter, 'catalog_product_entity', ['sku', 'name']);
        $this->assertSame(['sku'], $result);
    }

    public function testConflictTargetFallsBackToPrimaryWhenNoUniqueMatches(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('getIndexList')->willReturn([
            'PRIMARY' => ['INDEX_TYPE' => 'primary', 'COLUMNS_LIST' => ['entity_id']],
        ]);

        $result = $this->builder->conflictTarget($adapter, 't', ['entity_id', 'value']);
        $this->assertSame(['entity_id'], $result);
    }

    public function testConflictTargetIsEmptyWhenNoIndexColumnsAreAllPresent(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('getIndexList')->willReturn([
            'UNQ_A' => ['INDEX_TYPE' => 'unique', 'COLUMNS_LIST' => ['a', 'b']],
        ]);

        // only "a" is present in the insert, not "b" - index can't be a conflict target
        $result = $this->builder->conflictTarget($adapter, 't', ['a']);
        $this->assertSame([], $result);
    }

    public function testConflictTargetIsCaseInsensitive(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->method('getIndexList')->willReturn([
            'UNQ_SKU' => ['INDEX_TYPE' => 'unique', 'COLUMNS_LIST' => ['Sku']],
        ]);

        $result = $this->builder->conflictTarget($adapter, 't', ['SKU']);
        $this->assertSame(['Sku'], $result);
    }

    public function testConflictTargetStripsQuotesFromTableName(): void
    {
        $adapter = $this->createMock(AdapterInterface::class);
        $adapter->expects($this->once())
            ->method('getIndexList')
            ->with('catalog_product_entity')
            ->willReturn([]);

        $this->builder->conflictTarget($adapter, '"catalog_product_entity"', ['sku']);
    }

    public function testUpdateExpressionTellsStoredValueFromNewOne(): void
    {
        $this->assertSame(
            '"log"."count"+1',
            $this->builder->updateExpression('count+1', 'log', ['type', 'count'])
        );
        $this->assertSame(
            '"log"."count" + EXCLUDED."count"',
            $this->builder->updateExpression('`count` + VALUES(`count`)', 'log', ['count'])
        );
        $this->assertSame(
            "COUNT(\"log\".\"type\") || 'count' || log.count",
            $this->builder->updateExpression("COUNT(type) || 'count' || log.count", 'log', ['type', 'count'])
        );
    }

    public function testOnConflictClauseWithExpression(): void
    {
        $this->assertSame(
            ' ON CONFLICT ("id") DO UPDATE SET "at" = EXCLUDED."at", "count" = "log"."count"+1',
            $this->builder->onConflictClause(['id'], ['at'], ['count' => '"log"."count"+1'])
        );
    }

    public function testRowsGoInTheSameOrderForEveryProcess(): void
    {
        $rows = [['id' => 10, 'qty' => 1], ['id' => '9', 'qty' => 2], ['qty' => 3, 'id' => 100]];
        $ordered = $this->builder->inKeyOrder($rows, ['id']);
        $this->assertSame([2, 1, 3], array_column($ordered, 'qty'));
        $this->assertSame($ordered, $this->builder->inKeyOrder(array_reverse($rows), ['id']));
    }

    public function testOrderUsesEveryColumnOfTheKeyAndIgnoresCase(): void
    {
        $rows = [
            ['sku' => 'b', 'store' => 2, 'n' => 3],
            ['sku' => 'B', 'store' => 1, 'n' => 2],
            ['sku' => 'a', 'store' => 5, 'n' => 1],
        ];
        $this->assertSame([1, 2, 3], array_column($this->builder->inKeyOrder($rows, ['sku', 'store']), 'n'));
    }

    public function testRowsOfTheSameKeyKeepTheirOrder(): void
    {
        $rows = [['id' => 2, 'n' => 1], ['id' => 1, 'n' => 2], ['id' => 2, 'n' => 3], ['id' => null, 'n' => 4], ['id' => null, 'n' => 5]];
        $this->assertSame([4, 5, 2, 1, 3], array_column($this->builder->inKeyOrder($rows, ['id']), 'n'));
    }

    public function testNewIdsFollowTheGivenOrderWhenTheKeyIsAText(): void
    {
        $rewrites = [['request_path' => 'men/tops/a', 'store_id' => 1], ['request_path' => 'men/a', 'store_id' => 1]];
        $this->assertSame($rewrites, $this->builder->inKeyOrder($rewrites, ['request_path', 'store_id'], true));
        $values = [['entity_id' => 2, 'store_id' => 0], ['entity_id' => 1, 'store_id' => 0]];
        $this->assertSame(array_reverse($values), $this->builder->inKeyOrder($values, ['entity_id', 'store_id'], true));
    }

    public function testRowsThatCannotBeComparedStayAsTheyAre(): void
    {
        $rows = [['id' => 2], ['id' => new \Zend_Db_Expr('1')]];
        $this->assertSame($rows, $this->builder->inKeyOrder($rows, ['id']));
        $rows = [['id' => 2, 'a' => 1], ['id' => 1]];
        $this->assertSame($rows, $this->builder->inKeyOrder($rows, ['id']));
        $rows = [['id' => 2], ['id' => 1]];
        $this->assertSame($rows, $this->builder->inKeyOrder($rows, []));
    }
}
