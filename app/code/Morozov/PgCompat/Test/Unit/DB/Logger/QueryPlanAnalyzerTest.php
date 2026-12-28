<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Logger;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Logger\QueryIndexAnalyzer;
use Morozov\PgCompat\DB\Logger\QueryPlanAnalyzer;
use PHPUnit\Framework\TestCase;

class QueryPlanAnalyzerTest extends TestCase
{
    public function testReportsAScanOfALargeTableWithThePlan(): void
    {
        $plan = ['Node Type' => 'Sort', 'Plan Rows' => 5, 'Total Cost' => 9.5, 'Sort Key' => ['sku'], 'Plans' => [
            ['Node Type' => 'Seq Scan', 'Relation Name' => 'big', 'Plan Rows' => 5, 'Filter' => "(a ~~ '%7%')"],
        ]];
        $issues = $this->analyzer()->issues($plan, ['big' => 5000]);
        $this->assertSame('FILESORT', $issues[0]);
        $this->assertStringStartsWith('FULL TABLE SCAN big (5000 rows)', $issues[1]);
        $this->assertStringContainsString("Seq Scan on big (cost 0, rows 5) Filter: (a ~~ '%7%')", $issues[1]);
    }

    public function testSaysNothingAboutSmallTablesAndIndexes(): void
    {
        $this->assertSame([], $this->analyzer()->issues(['Node Type' => 'Seq Scan', 'Relation Name' => 'store'], []));
        $this->assertSame([], $this->analyzer()->issues(['Node Type' => 'Index Scan', 'Index Name' => 'i'], []));
    }

    public function testReportsOnlyASubqueryThatRunsForEveryRow(): void
    {
        $sub = ['Node Type' => 'Index Scan', 'Parent Relationship' => 'SubPlan', 'Subplan Name' => 'SubPlan 1'];
        $plan = ['Node Type' => 'Index Scan', 'Filter' => '(x = (SubPlan 1))', 'Plans' => [$sub]];
        $this->assertStringStartsWith('DEPENDENT SUBQUERY', $this->analyzer()->issues($plan, [])[0]);
        $plan['Filter'] = '(ANY (x = (hashed SubPlan 1).col1))';
        $this->assertSame([], $this->analyzer()->issues($plan, []));
    }

    public function testMysqlKeepsTheAnalyzerOfCore(): void
    {
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($this->createMock(Mysql::class));
        $core = $this->createMock(QueryIndexAnalyzer::class);
        $core->expects($this->once())->method('process')->with('SELECT 1', [])->willReturn(['NO INDEX']);
        $this->assertSame(['NO INDEX'], (new QueryPlanAnalyzer($resource, $core))->process('SELECT 1', []));
    }

    private function analyzer(): QueryPlanAnalyzer
    {
        return new QueryPlanAnalyzer(
            $this->createMock(ResourceConnection::class),
            $this->createMock(QueryIndexAnalyzer::class)
        );
    }
}
