<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\DB;

use Magento\Framework\DB\Platform\Quote;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Select as Part;
use Magento\Framework\DB\Select\SelectRenderer;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;
use Morozov\PgCompat\DB\PostgresSelect;
use PHPUnit\Framework\TestCase;

class PostgresSelectTest extends TestCase
{
    public function testPlainSelectIsNotChanged(): void
    {
        $select = $this->select()->from(['o' => 'orders'], ['id', 'n' => 'name'])->order('o.name');
        $this->assertSame('SELECT "o"."id", "o"."name" AS "n" FROM "orders" AS "o" ORDER BY "o"."name" ASC', $this->sql($select));
    }

    public function testUngroupedColumnTakesAnyValue(): void
    {
        $select = $this->select()
            ->from(['o' => 'orders'], ['status', 'name', 'total' => new \Zend_Db_Expr('SUM(o.price)')])
            ->group('o.status')->order('o.name');
        $this->assertSame(
            'SELECT "o"."status", any_value("o"."name") AS "name", SUM(o.price) AS "total" FROM "orders" AS "o"'
                . ' GROUP BY "o"."status" ORDER BY any_value("o"."name") ASC NULLS FIRST',
            $this->sql($select)
        );
    }

    public function testTableGroupedByItsPrimaryKeyIsNotChanged(): void
    {
        $select = $this->select()->from(['o' => 'orders'], ['*', 'x' => new \Zend_Db_Expr("CONCAT(o.name, 'a')")])
            ->group('o.id')->order('o.name');
        $this->assertStringNotContainsString('any_value', $this->sql($select));
    }

    public function testExpressionAndWildcardOfUngroupedTable(): void
    {
        $select = $this->select()->from(['o' => 'orders'], ['*', 'x' => new \Zend_Db_Expr("CONCAT(o.name, 'a')")])
            ->group('o.status');
        $this->assertSame(
            'SELECT any_value("o"."id") AS "id", "o"."status", any_value("o"."name") AS "name",'
                . ' any_value("o"."note") AS "note", any_value(CONCAT(o.name, \'a\')) AS "x" FROM "orders" AS "o" GROUP BY "o"."status"',
            $this->sql($select)
        );
    }

    public function testHavingUsesAliases(): void
    {
        $select = $this->select()->from(['o' => 'orders'], [
            'period' => new \Zend_Db_Expr('DATE(created_at)'),
            'total' => new \Zend_Db_Expr('COUNT(id)'),
        ])->group('period')->having("period LIKE 'total'")->having('total > 0 AND SUM(total) > 1');
        $this->assertStringEndsWith(
            "GROUP BY \"period\" HAVING ((DATE(created_at)) LIKE 'total') AND ((COUNT(id)) > 0 AND SUM(total) > 1)",
            $this->sql($select)
        );
        $this->assertCount(2, $select->getPart(Part::HAVING), 'The select itself must stay as it was');
    }

    public function testGroupedColumnIsTheSelectedOne(): void
    {
        $select = $this->select()->from(['i' => 'items'], ['store_id'])
            ->join(['s' => 'stock'], 's.id = i.id', [])->group('store_id');
        $this->assertStringEndsWith('GROUP BY "i"."store_id"', $this->sql($select));
    }

    public function testGroupedExpressionIsSortedAsItIs(): void
    {
        $period = new \Zend_Db_Expr('DATE(period)');
        $select = $this->select()->from(['o' => 'orders'], ['period' => $period])->group($period)->order($period);
        $this->assertMatchesRegularExpression('/ORDER BY DATE\(period\)[A-Z ]*$/', $this->sql($select));
    }

    public function testHavingTakesAnyValueOfUngroupedColumn(): void
    {
        $select = $this->select()->from(['i' => 'items'], ['sku'])->group('i.sku')
            ->having("i.qty > 1.5 AND i.sku <> 'a.b'");
        $this->assertStringEndsWith("HAVING (any_value(i.qty) > 1.5 AND i.sku <> 'a.b')", $this->sql($select));
    }

    public function testHavingWithoutGroupFiltersRows(): void
    {
        $select = $this->select()->from(['o' => 'orders'], ['n' => 'name'])->where('o.id > 1')->having('n = 2');
        $this->assertStringEndsWith('WHERE (o.id > 1) AND (("o"."name" = 2))', $this->sql($select));
    }

    public function testAliasInsideOrderExpression(): void
    {
        $select = $this->select()->from(['o' => 'orders'], ['low' => new \Zend_Db_Expr('o.a + 1')])
            ->order(new \Zend_Db_Expr('LEAST(low, o.b)'))->order('low');
        $this->assertStringEndsWith('ORDER BY LEAST((o.a + 1), o.b) ASC NULLS FIRST, "low" ASC NULLS FIRST', $this->sql($select));
    }

    public function testSortsByTheLastColumnOfTheSameName(): void
    {
        $select = $this->select()->from(['o' => 'orders'], ['qty' => 'note'])
            ->columns(['qty' => new \Zend_Db_Expr('SUM(o.id)')])->group('o.status')->order('qty DESC');
        $this->assertMatchesRegularExpression('/ORDER BY SUM\(o\.id\) DESC/', $this->sql($select));
        $this->assertStringContainsString(
            'ORDER BY "qty"',
            $this->sql($this->select()->from(['o' => 'orders'], ['qty' => 'note'])->order('qty DESC'))
        );
    }

    public function testNullIsTheLowestValueAsInMysql(): void
    {
        $select = $this->select()->from(['o' => 'orders'], ['id'])->order('o.id')->order('o.note DESC');
        $this->assertStringEndsWith('ORDER BY "o"."id" ASC, "o"."note" DESC NULLS LAST', $this->sql($select));
    }

    public function testKeyIsNotAddedToDistinctWrittenAsColumn(): void
    {
        $select = $this->select()->from(['o' => 'orders'], new \Zend_Db_Expr('DISTINCT name'))->order('name');
        $this->assertSame($select->assemble(), $select->assembleForResult());
    }

    public function testDistinctSelectsWhatItIsSortedBy(): void
    {
        $select = $this->select()->distinct()->from(['o' => 'orders'], ['*'])
            ->order('o.name')->order(new \Zend_Db_Expr('(o.a * 2)DESC'));
        $this->assertStringContainsString('"o"."*", (o.a * 2) AS "pgcompat_order_1" FROM', $this->sql($select));
    }

    public function testKnownExpressionGivenAsTextIsNotQuoted(): void
    {
        $range = "(TO_CHAR((o.name + 1), 'HH24')||'00')";
        $select = $this->select()->from(['o' => 'orders'], ['range' => new \Zend_Db_Expr($range)])
            ->group($range)->order('CASE WHEN o.note > 0 THEN 1 ELSE 0 END desc');
        $sql = $this->sql($select);
        $this->assertStringContainsString('GROUP BY ' . $range . ' ORDER BY any_value(CASE WHEN o.note', $sql);
    }

    public function testUnknownTextInOrderStaysQuoted(): void
    {
        $text = 'CASE WHEN (select 1) THEN 1 ELSE 0 END';
        $select = $this->select()->from(['o' => 'orders'], ['id'])->order($text);
        $this->assertStringContainsString('"' . $text . '"', $this->sql($select));
    }

    public function testAggregateWithoutGroupMakesOneRow(): void
    {
        $select = $this->select()->from(['o' => 'orders'], [
            'total' => new \Zend_Db_Expr('COUNT(*)'),
            'name',
            'sub' => new \Zend_Db_Expr('CASE WHEN (SELECT COUNT(x) FROM (y) WHERE z = o.id) = 0 THEN 1 END'),
        ])->order('o.name');
        $this->assertSame(
            'SELECT COUNT(*) AS "total", any_value("o"."name") AS "name", any_value(CASE WHEN (SELECT COUNT(x)'
                . ' FROM (y) WHERE z = o.id) = 0 THEN 1 END) AS "sub" FROM "orders" AS "o"',
            $this->sql($select)
        );
    }

    public function testAggregateInsideSubqueryOrWindowKeepsRows(): void
    {
        $select = $this->select()->from(['o' => 'orders'], [
            'id',
            'sub' => new \Zend_Db_Expr('(SELECT MAX(x) FROM y WHERE z = o.id)'),
            'n' => new \Zend_Db_Expr('SUM(o.id) OVER (ORDER BY o.id)'),
        ]);
        $this->assertStringNotContainsString('any_value', $this->sql($select));
    }

    public function testRowsComeInTheOrderOfThePrimaryKey(): void
    {
        $select = $this->select()->from(['o' => 'orders'], ['name'])->limit(5);
        $this->assertStringContainsString('ORDER BY "o"."id" ASC', $select->assembleForResult());
        $this->assertStringNotContainsString('ORDER BY', $select->assemble(), 'Subqueries are not sorted');

        $sorted = $this->select()->from(['o' => 'orders'], ['name'])->order('o.name');
        $this->assertMatchesRegularExpression(
            '/ORDER BY "o"\."name"[A-Z ]*, "o"\."id" ASC$/',
            rtrim($sorted->assembleForResult())
        );
        $total = $this->select()->from(['o' => 'orders'], ['n' => new \Zend_Db_Expr('COUNT(*)')]);
        $this->assertSame($total->assemble(), $total->assembleForResult());
    }

    /**
     * MySQL reads the index of a list backwards, and equal rows come by the key downwards.
     */
    public function testEqualRowsOfAListTableFollowTheDirectionOfItsOnlyOrder(): void
    {
        $down = $this->select()->from(['g' => 'orders_grid'], ['name'])->order('g.note DESC');
        $this->assertStringEndsWith(
            'ORDER BY "g"."note" DESC NULLS LAST, "g"."id" DESC',
            rtrim($down->assembleForResult())
        );
        $up = $this->select()->from(['g' => 'orders_grid'], ['name'])->order('g.note ASC');
        $this->assertStringEndsWith('ORDER BY "g"."note" ASC NULLS FIRST, "g"."id" ASC', rtrim($up->assembleForResult()));

        $two = $this->select()->from(['g' => 'orders_grid'], ['name'])->order(['g.note DESC', 'g.status DESC']);
        $this->assertStringEndsWith('"g"."status" DESC, "g"."id" ASC', rtrim($two->assembleForResult()));
        $other = $this->select()->from(['o' => 'orders'], ['name'])->order('o.note DESC');
        $this->assertStringEndsWith('"o"."note" DESC NULLS LAST, "o"."id" ASC', rtrim($other->assembleForResult()));
    }

    private function sql(Select $select): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $select->assemble()));
    }

    private function select(): PostgresSelect
    {
        $adapter = $this->getMockBuilder(Postgres::class)->disableOriginalConstructor()
            ->onlyMethods(['describeTable', 'quoteIdentifier', 'quoteInto', 'supportStraightJoin',
                'isGeneratedExpression', 'isListTable'])->getMock();
        $adapter->method('isListTable')->willReturnCallback(static fn (string $table) => $table === 'orders_grid');
        $adapter->method('describeTable')->willReturn([
            'id' => ['COLUMN_NAME' => 'id', 'PRIMARY' => true],
            'status' => ['COLUMN_NAME' => 'status', 'PRIMARY' => false],
            'name' => ['COLUMN_NAME' => 'name', 'PRIMARY' => false],
            'note' => ['COLUMN_NAME' => 'note', 'PRIMARY' => false, 'NULLABLE' => true],
        ]);
        $quoteIdentifier = static fn ($name) => $name instanceof \Zend_Db_Expr ? (string) $name : implode('.', array_map(
            static fn ($part) => '"' . $part . '"',
            is_array($name) ? $name : explode('.', (string) $name)
        ));
        $adapter->method('quoteIdentifier')->willReturnCallback($quoteIdentifier);
        $adapter->method('quoteInto')->willReturnArgument(0);
        $adapter->method('isGeneratedExpression')->willReturnCallback(
            static fn (string $sql) => $sql === 'CASE WHEN o.note > 0 THEN 1 ELSE 0 END'
        );
        $quote = $this->createMock(Quote::class);
        $quote->method('quoteIdentifier')->willReturnCallback($quoteIdentifier);
        $as = static fn ($name, $alias) => $quoteIdentifier($name)
            . ($alias === null || (is_array($name) && end($name) === $alias) ? '' : ' AS "' . $alias . '"');
        $quote->method('quoteColumnAs')->willReturnCallback($as);
        $quote->method('quoteTableAs')->willReturnCallback($as);
        $renderers = [];
        foreach (['Columns' => Part::COLUMNS, 'From' => Part::FROM, 'Where' => Part::WHERE, 'Group' => Part::GROUP,
            'Having' => Part::HAVING, 'Order' => Part::ORDER] as $name => $part) {
            $class = '\Magento\Framework\DB\Select\\' . $name . 'Renderer';
            $renderers[] = ['renderer' => new $class($quote), 'sort' => count($renderers), 'part' => $part];
        }
        return new PostgresSelect($adapter, new SelectRenderer($renderers));
    }
}
