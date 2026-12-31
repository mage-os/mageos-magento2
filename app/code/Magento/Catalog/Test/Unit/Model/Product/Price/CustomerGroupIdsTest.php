<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\Model\Product\Price;

use Magento\Catalog\Model\Product\Price\CustomerGroupIds;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests the search of a customer group by its code
 */
class CustomerGroupIdsTest extends TestCase
{
    /**
     * @var AdapterInterface|MockObject
     */
    private $connection;

    /**
     * @var CustomerGroupIds
     */
    private $model;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('order')->willReturnSelf();
        $this->connection = $this->createMock(AdapterInterface::class);
        $this->connection->method('select')->willReturn($select);
        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($this->connection);
        $this->model = new CustomerGroupIds($resourceConnection);
    }

    /**
     * @return void
     */
    public function testGroupIsFoundInAnyCase(): void
    {
        $this->connection->method('fetchPairs')->willReturn([
            0 => 'NOT LOGGED IN',
            2 => 'Großhandel',
            5 => 'GROßHANDEL',
        ]);

        $this->assertSame(0, $this->model->getByCode('not logged in'));
        foreach (['Großhandel', 'großhandel', 'GROßHANDEL'] as $code) {
            $this->assertSame(2, $this->model->getByCode($code));
        }
        $this->assertNull($this->model->getByCode('Gros'));
    }

    /**
     * The number of queries depends neither on the number of groups nor on the number of unknown codes
     *
     * @return void
     */
    public function testAllCodesNeedOneQuery(): void
    {
        $groups = array_map(static fn (int $id): string => "Group $id", range(0, 1500));
        $this->connection->expects($this->once())->method('fetchPairs')->willReturn($groups);

        for ($i = 0; $i < 40; $i++) {
            $this->assertSame($i, $this->model->getByCode("group $i"));
            $this->assertNull($this->model->getByCode("unknown $i"));
        }
    }

    /**
     * @return void
     */
    public function testNoGroupsAreReadOnlyOnce(): void
    {
        $this->connection->expects($this->once())->method('fetchPairs')->willReturn([]);

        $this->assertNull($this->model->getByCode('first'));
        $this->assertNull($this->model->getByCode('second'));
    }

    /**
     * @return void
     */
    public function testGroupsAreReadAgainAfterReset(): void
    {
        $this->connection->expects($this->exactly(2))
            ->method('fetchPairs')
            ->willReturnOnConsecutiveCalls([1 => 'General'], [1 => 'General', 7 => 'New']);

        $this->assertNull($this->model->getByCode('new'));
        $this->model->_resetState();
        $this->assertSame(7, $this->model->getByCode('new'));
    }
}
