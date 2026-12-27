<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\BackwardCompatibility\CatalogInventory\Model\Source;

use Magento\CatalogInventory\Model\Source\Stock;
use Magento\Eav\Model\Entity\Collection\AbstractCollection;
use Magento\Framework\DB\Select;
use Magento\Framework\EntityManager\EntityMetadata;
use Magento\Framework\EntityManager\MetadataPool;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class StockTest extends TestCase
{
    /**
     * @var Stock
     */
    private $model;

    /**
     * @var MetadataPool|MockObject
     */
    private $metadataPool;

    protected function setUp(): void
    {
        $this->metadataPool = $this->getMockBuilder(MetadataPool::class)
            ->disableOriginalConstructor()
            ->getMock();

        $manager = $this->createStub(\Magento\Framework\Module\Manager::class);
        $manager->method('isEnabled')->willReturn(true);
        $this->model = new Stock($this->metadataPool, $manager);
    }

    public function testNoInventorySortWhenTablesAreUnavailable(): void
    {
        $manager = $this->createMock(\Magento\Framework\Module\Manager::class);
        $manager->expects(self::once())->method('isEnabled')->with('Magento_CatalogInventory')->willReturn(false);
        $this->metadataPool->expects(self::never())->method('getMetadata');
        $model = new Stock($this->metadataPool, $manager);
        $collection = $this->createMock(\Magento\Catalog\Model\ResourceModel\Product\Collection::class);
        $collection->expects(self::never())->method('joinField');
        self::assertSame($model, $model->addValueSortToCollection($collection));
    }

    public function testAddValueSortToCollection()
    {
        $entityMetadata = $this->getMockBuilder(EntityMetadata::class)
            ->disableOriginalConstructor()
            ->getMock();
        $entityMetadata->expects($this->once())
            ->method('getLinkField')
            ->willReturn('entity_id');
        $this->metadataPool->expects($this->once())
            ->method('getMetadata')
            ->willReturn($entityMetadata);

        $selectMock = $this->createMock(Select::class);
        $collectionMock = $this->createMock(AbstractCollection::class);
        $collectionMock->expects($this->atLeastOnce())->method('getSelect')->willReturn($selectMock);
        $collectionMock->expects($this->atLeastOnce())->method('getTable')->willReturn('cataloginventory_stock_item');
        $collectionMock->expects($this->exactly(3))->method('joinField')
            ->willReturnCallback(fn($param) => match ([$param]) {
                ['child_id'] => $collectionMock,
                ['child_stock'] => $collectionMock,
                ['parent_stock'] => $collectionMock
            });

        $selectMock->expects($this->once())
            ->method('group')
            ->with('e.entity_id')
            ->willReturnSelf();
        $selectMock->expects($this->once())
            ->method('order')
            ->with('stock DESC')
            ->willReturnSelf();

        $this->model->addValueSortToCollection($collectionMock);
    }
}
