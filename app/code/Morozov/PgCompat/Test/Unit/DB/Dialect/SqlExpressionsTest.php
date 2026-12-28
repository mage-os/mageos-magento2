<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\DB\Dialect;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Stdlib\DateTime;
use Morozov\PgCompat\DB\Connection\EmptyIdCondition;
use Morozov\PgCompat\DB\Dialect\SqlExpressions;
use PHPUnit\Framework\TestCase;

class SqlExpressionsTest extends TestCase
{
    /**
     * @var SqlExpressions
     */
    private SqlExpressions $sql;
    /**
     * @var AdapterInterface
     */
    private AdapterInterface $adapter;

    protected function setUp(): void
    {
        $this->sql = new SqlExpressions(new DateTime(), new EmptyIdCondition());
        $this->adapter = $this->createMock(AdapterInterface::class);
        $this->adapter->method('quote')->willReturnCallback(static fn ($v) => "'" . $v . "'");
        $this->adapter->method('quoteInto')->willReturnCallback(
            static function (string $text, $value) {
                if (is_array($value)) {
                    $value = implode(', ', $value);
                }
                return str_replace('?', (string) $value, $text);
            }
        );
    }

    public function testMysqlUnboundedValueBecomesTheLargestBigint(): void
    {
        $this->assertSame('COALESCE(price, 9223372036854775807)', (string) $this->sql->ifNull('price', '~0'));
        $this->assertSame(
            'CASE WHEN a THEN b ELSE 9223372036854775807 END',
            (string) $this->sql->check('a', 'b', '~0')
        );
    }

    public function testCheckAndIfNull(): void
    {
        $this->assertSame(
            'CASE WHEN a THEN 1 ELSE 0 END',
            (string) $this->sql->check('a', '1', '0')
        );
        $this->assertSame(
            'CASE WHEN (1=1) THEN 1 ELSE 0 END',
            (string) $this->sql->check(new \Zend_Db_Expr('1=1'), '1', '0')
        );
        $this->assertSame('COALESCE(x, 0)', (string) $this->sql->ifNull('x'));
        $this->assertSame(
            'COALESCE((x), y)',
            (string) $this->sql->ifNull(new \Zend_Db_Expr('x'), 'y')
        );
    }

    public function testCaseGroupConcatFieldAndMath(): void
    {
        $this->assertSame(
            'CASE status WHEN 1 THEN a ELSE z END',
            (string) $this->sql->caseSql('status', [1 => 'a'], 'z')
        );
        $this->assertSame('(a || b)', (string) $this->sql->concat($this->adapter, ['a', 'b']));
        $this->assertSame(
            "CONCAT_WS('|', a, b)",
            (string) $this->sql->concat($this->adapter, ['a', 'b'], '|')
        );
        $this->assertSame('LENGTH(sku)', (string) $this->sql->length('sku'));
        $this->assertSame(
            "string_agg(sku::text, ',')",
            (string) $this->sql->groupConcat($this->adapter, 'sku')
        );
        $this->assertSame(
            "string_agg(DISTINCT sku::text, '|' ORDER BY sku)",
            (string) $this->sql->groupConcat($this->adapter, 'sku', '|', 'sku', true)
        );
        $this->assertSame('NULL', (string) $this->sql->field('s', []));
        $this->assertSame(
            '(CASE s WHEN 1 THEN 1 WHEN 2 THEN 2 ELSE 0 END)',
            (string) $this->sql->field('s', [1, '', 2])
        );
        $this->assertSame('CASE WHEN num_nulls(1, 2) = 0 THEN LEAST(1, 2) END', (string) $this->sql->least(['1', '2']));
        $this->assertSame('CASE WHEN num_nulls(1, 2) = 0 THEN GREATEST(1, 2) END', (string) $this->sql->greatest(['1', '2']));
    }

    public function testDateExpressions(): void
    {
        $this->assertSame(
            "(d + INTERVAL '1 DAY')",
            (string) $this->sql->dateAdd('d', 1, AdapterInterface::INTERVAL_DAY)
        );
        $this->assertSame(
            "(d - INTERVAL '2 HOUR')",
            (string) $this->sql->dateSub('d', 2, AdapterInterface::INTERVAL_HOUR)
        );
        $this->assertSame(
            "TO_CHAR(d, 'YYYY-MM')",
            (string) $this->sql->dateFormat($this->adapter, 'd', '%Y-%m')
        );
        $this->assertSame('(d)::date', (string) $this->sql->datePart('d'));
        $this->assertSame('SUBSTRING(s, 2)', (string) $this->sql->substring('s', 2));
        $this->assertSame('SUBSTRING(s, 2, 3)', (string) $this->sql->substring('s', 2, 3));
        $this->assertSame('STDDEV_SAMP(x)', (string) $this->sql->standardDeviation('x'));
        $this->assertSame(
            'EXTRACT(YEAR FROM d)',
            (string) $this->sql->dateExtract('d', AdapterInterface::INTERVAL_YEAR)
        );
        $this->expectException(\Zend_Db_Exception::class);
        $this->sql->dateAdd('d', 1, 'not-a-unit');
    }

    public function testPrepareColumnValue(): void
    {
        $expr = new \Zend_Db_Expr('keep');
        $this->assertSame($expr, $this->sql->prepareColumnValue($this->adapter, [], $expr));
        $this->assertSame('raw', $this->sql->prepareColumnValue($this->adapter, [], 'raw'));
        $this->assertNull($this->sql->prepareColumnValue(
            $this->adapter,
            ['DATA_TYPE' => 'int', 'NULLABLE' => true],
            null
        ));
        $this->assertSame(5, $this->sql->prepareColumnValue(
            $this->adapter,
            ['DATA_TYPE' => 'int', 'NULLABLE' => false],
            '5'
        ));
        $this->assertSame('10', $this->sql->prepareColumnValue(
            $this->adapter,
            ['DATA_TYPE' => 'bigint', 'NULLABLE' => false],
            '10.2'
        ));
        $this->assertIsFloat($this->sql->prepareColumnValue(
            $this->adapter,
            ['DATA_TYPE' => 'decimal', 'PRECISION' => 6, 'SCALE' => 2, 'NULLABLE' => false],
            '1.2'
        ));
        $this->assertNull($this->sql->prepareColumnValue(
            $this->adapter,
            ['DATA_TYPE' => 'varchar', 'NULLABLE' => true],
            ''
        ));
        $this->assertSame('x', $this->sql->prepareColumnValue(
            $this->adapter,
            ['DATA_TYPE' => 'text', 'NULLABLE' => false],
            'x'
        ));
    }

    public function testPrepareSqlCondition(): void
    {
        $this->assertSame('sku = abc', $this->sql->prepareSqlCondition($this->adapter, 'sku', 'abc'));
        $this->assertSame('entity_id = 0', $this->sql->prepareSqlCondition($this->adapter, 'entity_id', ''));
        $this->assertSame(
            'price >= 1 AND price <= 9',
            $this->sql->prepareSqlCondition($this->adapter, 'price', ['from' => 1, 'to' => 9])
        );
        $this->assertSame(
            'entity_id IN(0)',
            $this->sql->prepareSqlCondition($this->adapter, 'entity_id', ['in' => ['']])
        );
        $this->assertSame(
            'sku IN(a, b)',
            $this->sql->prepareSqlCondition($this->adapter, 'sku', ['in' => 'a,b'])
        );
        $this->assertSame(
            'sku IS NULL',
            $this->sql->prepareSqlCondition($this->adapter, 'sku', ['seq' => ''])
        );
        $this->assertSame(
            'sku != x',
            $this->sql->prepareSqlCondition($this->adapter, 'sku', ['sneq' => 'x'])
        );
        $this->assertSame(
            '((sku = a) OR (sku = b))',
            $this->sql->prepareSqlCondition($this->adapter, 'sku', [['eq' => 'a'], ['eq' => 'b']])
        );
        $this->assertSame(
            'entity_id = 0',
            $this->sql->prepareSqlCondition($this->adapter, 'entity_id', ['eq' => ''])
        );
    }

    public function testCoerceQuoteIntoValue(): void
    {
        $this->assertSame('0', (string) $this->sql->coerceQuoteIntoValue('entity_id IN (?)', ['']));
        $this->assertSame('0', (string) $this->sql->coerceQuoteIntoValue('entity_id = ?', ''));
        $this->assertSame('x', $this->sql->coerceQuoteIntoValue('sku = ?', 'x'));
        $this->assertSame(5, $this->sql->coerceQuoteIntoValue("a = 'x' AND b = ?", 5));
        $this->assertInstanceOf(\Zend_Db_Expr::class, $this->sql->coerceQuoteIntoValue("REPLACE(a, ',?,', ',')", 5));
        $this->assertSame('5', (string) $this->sql->coerceQuoteIntoValue("REPLACE(a, ',?,', ',')", 5));
    }
}
