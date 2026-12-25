<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Dialect;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\LocalizedException;
use Morozov\PgCompat\DB\Dialect\SelectWriteSql;
use PHPUnit\Framework\TestCase;

class SelectWriteSqlTest extends TestCase
{
    /**
     * @var SelectWriteSql
     */
    private SelectWriteSql $writer;
    /**
     * @var AdapterInterface
     */
    private AdapterInterface $adapter;

    protected function setUp(): void
    {
        $this->writer = new SelectWriteSql();
        $this->adapter = $this->createMock(AdapterInterface::class);
        $this->adapter->method('quoteIdentifier')->willReturnCallback(
            static function ($v) {
                if (is_array($v)) {
                    return '"' . implode('"."', $v) . '"';
                }
                return '"' . $v . '"';
            }
        );
        $this->adapter->method('quoteTableAs')->willReturnCallback(
            static function ($table, $alias = null) {
                $sql = '"' . $table . '"';
                if ($alias !== null && $alias !== $table) {
                    $sql .= ' AS "' . $alias . '"';
                } elseif ($alias !== null) {
                    $sql .= ' AS "' . $alias . '"';
                }
                return $sql;
            }
        );
    }

    public function testUpdateFromSelectBuildsFromJoinAndWhere(): void
    {
        $select = $this->createMock(Select::class);
        $select->method('getPart')->willReturnCallback(static function ($part) {
            return match ($part) {
                Select::FROM => [
                    'i' => [
                        'schema' => 'public',
                        'tableName' => 'idx',
                        'joinCondition' => 'i.entity_id = t.entity_id',
                    ],
                ],
                Select::COLUMNS => [
                    ['i', 'price', 'price'],
                    ['i', new \Zend_Db_Expr('1'), 'flag'],
                ],
                Select::WHERE => ['(t.sku = \'x\')'],
                default => [],
            };
        });

        $sql = $this->writer->updateFromSelect($this->adapter, $select, 't');
        $this->assertStringContainsString('UPDATE "t" AS "t" SET', $sql);
        $this->assertStringContainsString('"price" = "i"."price"', $sql);
        $this->assertStringContainsString('FROM "public"."idx" AS "i"', $sql);
        $this->assertStringContainsString('WHERE (i.entity_id = t.entity_id)', $sql);
        $this->assertStringContainsString("(t.sku = 'x')", $sql);
    }

    public function testUpdateFromSelectThrowsWhenNoColumns(): void
    {
        $select = $this->createMock(Select::class);
        $select->method('getPart')->willReturn([]);
        $this->expectException(LocalizedException::class);
        $this->writer->updateFromSelect($this->adapter, $select, ['alias' => 'table']);
    }

    public function testDeleteFromSelectUsesCtid(): void
    {
        $select = $this->getMockBuilder(Select::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getPart', 'reset', 'columns', 'assemble'])
            ->getMock();
        $select->method('getPart')->willReturn([
            'e' => ['tableName' => 'catalog_product_entity'],
        ]);
        $select->method('reset')->willReturnSelf();
        $select->method('columns')->willReturnSelf();
        $select->method('assemble')->willReturn('SELECT "e".ctid FROM ...');

        $sql = $this->writer->deleteFromSelect($this->adapter, $select, 'catalog_product_entity');
        $this->assertStringContainsString('DELETE FROM "catalog_product_entity" AS "e"', $sql);
        $this->assertStringContainsString('"e".ctid IN (SELECT "e".ctid FROM ...)', $sql);
    }
}
