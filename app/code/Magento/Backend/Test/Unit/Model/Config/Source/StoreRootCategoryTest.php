<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backend\Test\Unit\Model\Config\Source;

use Magento\Backend\Model\Config\Source\StoreRootCategory;
use Magento\Framework\Data\OptionSourceInterface;
use PHPUnit\Framework\TestCase;

class StoreRootCategoryTest extends TestCase
{
    public function testReturnsTheOptionsOfAllSources(): void
    {
        $options = [['label' => '-- Please Select a Category --', 'value' => ''], ['label' => 'Root', 'value' => 2]];
        $source = $this->createStub(OptionSourceInterface::class);
        $source->method('toOptionArray')->willReturn($options);

        $this->assertSame($options, (new StoreRootCategory(['catalog' => $source]))->toOptionArray());
    }

    public function testReturnsNoOptionsWithoutSources(): void
    {
        $this->assertSame([], (new StoreRootCategory())->toOptionArray());
    }
}
