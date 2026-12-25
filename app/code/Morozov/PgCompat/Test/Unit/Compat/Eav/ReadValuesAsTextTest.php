<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\Compat\Eav;

use Magento\Eav\Model\ResourceModel\Helper;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Select;
use Morozov\PgCompat\Compat\Eav\ReadValuesAsText;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;
use PHPUnit\Framework\TestCase;

class ReadValuesAsTextTest extends TestCase
{
    public function testOnlyTheValueIsCastAndNoColumnIsLost(): void
    {
        $connection = $this->createStub(Postgres::class);
        $connection->method('describeTable')->willReturn(['value_id' => [], 'store_id' => [], 'value' => [], 'own' => []]);
        $connection->method('quoteIdentifier')->willReturn('"t"."value"');
        $connection->method('castToText')->willReturnCallback(static fn ($sql) => new \Zend_Db_Expr("($sql)::text"));
        $select = $this->createMock(Select::class);
        $select->method('getConnection')->willReturn($connection);
        $select->method('getPart')->willReturnMap([
            [Select::FROM, ['t' => ['tableName' => 'brand_int']]],
            [Select::COLUMNS, [['t', '*', null]]],
        ]);
        $select->expects(self::once())->method('setPart')->with(Select::COLUMNS, [
            ['t', 'value_id', null],
            ['t', 'store_id', null],
            ['t', new \Zend_Db_Expr('("t"."value")::text'), 'value'],
            ['t', 'own', null],
        ]);
        $this->plugin(['int' => [$select]]);
    }

    public function testMysqlAndAnEntityWithoutAttributesAreLeftAlone(): void
    {
        $select = $this->createMock(Select::class);
        $select->method('getConnection')->willReturn($this->createStub(Mysql::class));
        $select->expects(self::never())->method('setPart');
        $this->plugin(['int' => [$select]]);
        $this->plugin([]);
    }

    private function plugin(array $selects): void
    {
        (new ReadValuesAsText())->beforeGetLoadAttributesSelectGroups($this->createStub(Helper::class), $selects);
    }
}
