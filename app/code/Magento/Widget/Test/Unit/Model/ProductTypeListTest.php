<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Widget\Test\Unit\Model;

use Magento\Widget\Model\ProductTypeList;
use Magento\Widget\Model\ProductTypeListInterface;
use PHPUnit\Framework\TestCase;

class ProductTypeListTest extends TestCase
{
    public function testReturnsTheTypesOfAllLists(): void
    {
        $types = ['simple' => ['label' => 'Simple Product'], 'virtual' => ['label' => 'Virtual Product']];
        $list = $this->createStub(ProductTypeListInterface::class);
        $list->method('getTypes')->willReturn($types);

        $this->assertSame($types, (new ProductTypeList(['catalog' => $list]))->getTypes());
    }

    public function testReturnsNoTypesWithoutLists(): void
    {
        $this->assertSame([], (new ProductTypeList())->getTypes());
    }
}
