<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Reports\Test\Unit\Ui\Component\Listing\Columns;

use Magento\Catalog\Model\ResourceModel\Product\Collection as ProductCollection;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Select\SelectRenderer;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponent\Processor;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Reports\Model\ResourceModel\Product\UnitsSold;
use Magento\Reports\Ui\Component\Listing\Columns\SalesRank;
use Magento\Ui\DataProvider\AbstractDataProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class SalesRankTest extends TestCase
{
    /**
     * @var ContextInterface&Stub
     */
    private ContextInterface $context;

    /**
     * @var UnitsSold&MockObject
     */
    private UnitsSold $unitsSold;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->context = $this->createStub(ContextInterface::class);
        $this->context->method('getProcessor')->willReturn($this->createStub(Processor::class));
        $this->unitsSold = $this->createMock(UnitsSold::class);
    }

    public function testGradesProductsAgainstTheBestSeller(): void
    {
        $this->unitsSold->expects($this->once())
            ->method('getUnitsSold')
            ->with([1, 2, 3, 4, 5, 6], '2026-11-15')
            ->willReturn([1 => 120.0, 2 => 98.0, 3 => 44.0, 4 => 30.0, 5 => 400.0]);
        $this->unitsSold->expects($this->once())->method('getTopUnitsSold')->with('2026-11-15')->willReturn(120.0);

        $items = $this->createColumn()->prepareDataSource($this->getDataSource([1, 2, 3, 4, 5, 6]))['data']['items'];

        $this->assertSame(
            ['grade' => 'A', 'severity' => 'notice', 'units' => 120.0, 'share' => 100],
            $items[0]['sales_rank']
        );
        $this->assertSame(
            ['grade' => 'B', 'severity' => 'notice', 'units' => 98.0, 'share' => 81],
            $items[1]['sales_rank']
        );
        $this->assertSame(
            ['grade' => 'E', 'severity' => 'critical', 'units' => 44.0, 'share' => 36],
            $items[2]['sales_rank']
        );
        $this->assertSame('F', $items[3]['sales_rank']['grade'], '25% of the best seller is below grade E');
        $this->assertSame(
            ['grade' => 'A', 'severity' => 'notice', 'units' => 400.0, 'share' => 100],
            $items[4]['sales_rank'],
            'A parent that adds up its children can outsell the best-selling item'
        );
        $this->assertNull($items[5]['sales_rank'], 'Products without sales get no grade');
    }

    public function testSkipsTheBestSellerQueryWithoutSales(): void
    {
        $this->unitsSold->method('getUnitsSold')->willReturn([]);
        $this->unitsSold->expects($this->never())->method('getTopUnitsSold');

        $items = $this->createColumn()->prepareDataSource($this->getDataSource([1]))['data']['items'];

        $this->assertNull($items[0]['sales_rank']);
    }

    public function testLeavesAnEmptyPageUntouched(): void
    {
        $this->unitsSold->expects($this->never())->method('getUnitsSold');
        $dataSource = ['data' => ['items' => []]];

        $this->assertSame($dataSource, $this->createColumn()->prepareDataSource($dataSource));
    }

    public function testUsesCustomGrades(): void
    {
        $this->unitsSold->method('getUnitsSold')->willReturn([1 => 60.0, 2 => 40.0]);
        $this->unitsSold->method('getTopUnitsSold')->willReturn(100.0);
        $column = $this->createColumn(
            grades: [
                'Slow' => ['min_share' => 0, 'severity' => 'critical'],
                'Top' => ['min_share' => 50, 'severity' => 'notice'],
            ]
        );

        $items = $column->prepareDataSource($this->getDataSource([1, 2]))['data']['items'];

        $this->assertSame('Top', $items[0]['sales_rank']['grade']);
        $this->assertSame('Slow', $items[1]['sales_rank']['grade']);
    }

    public function testShowsThePeriodInTheLabel(): void
    {
        $column = $this->createColumn(periodDays: '60');
        $column->prepare();

        $this->assertSame('Sales Rank (60 days)', (string)$column->getData('config')['label']);
    }

    /**
     * @param string $direction
     * @param string $expectedOrder
     * @return void
     */
    #[DataProvider('sortingDirections')]
    public function testSortsByUnitsSold(string $direction, string $expectedOrder): void
    {
        $adapter = $this->createStub(Mysql::class);
        $renderer = $this->createStub(SelectRenderer::class);
        $select = (new Select($adapter, $renderer))->from(['e' => 'catalog_product_entity']);
        $unitsSelect = new Select($adapter, $renderer);
        $this->unitsSold->expects($this->once())->method('getSelect')->with('2026-11-15')->willReturn($unitsSelect);

        $collection = $this->createStub(ProductCollection::class);
        $collection->method('getSelect')->willReturn($select);
        $dataProvider = $this->createStub(AbstractDataProvider::class);
        $dataProvider->method('getCollection')->willReturn($collection);
        $this->context->method('getDataProvider')->willReturn($dataProvider);
        $this->context->method('getRequestParam')
            ->willReturn(['field' => 'sales_rank', 'direction' => $direction]);

        $this->createColumn()->prepare();

        $join = $select->getPart(Select::FROM)['sales_rank'];
        $this->assertSame(Select::LEFT_JOIN, $join['joinType']);
        $this->assertSame($unitsSelect, $join['tableName']);
        $order = $select->getPart(Select::ORDER);
        $this->assertSame('COALESCE(sales_rank.units_sold, 0) ' . $expectedOrder, (string)$order[0]);
        $this->assertSame(['e.entity_id', Select::SQL_ASC], $order[1]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function sortingDirections(): array
    {
        return [
            'ascending lists grade A first' => ['asc', Select::SQL_DESC],
            'descending lists unsold products first' => ['desc', Select::SQL_ASC],
        ];
    }

    public function testIgnoresSortingByOtherColumns(): void
    {
        $this->context->method('getRequestParam')->willReturn(['field' => 'sku', 'direction' => 'asc']);
        $this->unitsSold->expects($this->never())->method('getSelect');

        $this->createColumn()->prepare();
    }

    /**
     * @param string $periodDays
     * @param array $grades
     * @return SalesRank
     */
    private function createColumn(string $periodDays = '30', array $grades = []): SalesRank
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([[SalesRank::XML_PATH_PERIOD, 'default', null, $periodDays]]);
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('date')->willReturnCallback(
            static fn (): \DateTime => new \DateTime('2026-12-14 10:00:00')
        );

        return new SalesRank(
            $this->context,
            $this->createStub(UiComponentFactory::class),
            $this->unitsSold,
            $scopeConfig,
            $timezone,
            [],
            ['name' => 'sales_rank'],
            $grades
        );
    }

    /**
     * @param int[] $productIds
     * @return array
     */
    private function getDataSource(array $productIds): array
    {
        return [
            'data' => [
                'items' => array_map(static fn (int $id): array => ['entity_id' => (string)$id], $productIds),
            ],
        ];
    }
}
