<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\BackwardCompatibility\Checkout\Model\ResourceModel;

use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Checkout\Model\ResourceModel\Cart;
use Magento\Framework\Model\ResourceModel\Db\Context;
use Magento\Framework\Module\Manager;
use PHPUnit\Framework\TestCase;

/**
 * Verify catalog reads with no quote tables or database connection.
 */
class CartTest extends TestCase
{
    public function testNoCartStorage(): void
    {
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn(false);
        $resource = new Cart($this->createStub(Context::class), moduleManager: $modules);
        $collection = $this->createMock(Collection::class);
        $collection->expects(self::never())->method('getSelect');

        self::assertSame(['items_qty' => 0, 'items_count' => 0], $resource->fetchItemsSummary(123));
        self::assertSame([], $resource->fetchItems(123));
        self::assertSame($resource, $resource->addExcludeProductFilter($collection, 123));
    }
}
