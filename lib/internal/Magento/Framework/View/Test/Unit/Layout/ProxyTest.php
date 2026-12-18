<?php
/**
 * Copyright 2026 Mage-OS
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\View\Test\Unit\Layout;

use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Layout;
use Magento\Framework\View\Layout\Proxy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProxyTest extends TestCase
{
    /**
     * @param bool $isBuilding
     */
    #[DataProvider('isBuildingDataProvider')]
    public function testIsBuildingDelegatesToSubject(bool $isBuilding): void
    {
        $subject = $this->createMock(Layout::class);
        $subject->expects($this->once())->method('isBuilding')->willReturn($isBuilding);
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->method('get')->with(Layout::class)->willReturn($subject);

        $proxy = new Proxy($objectManager, Layout::class, true);

        $this->assertSame($isBuilding, $proxy->isBuilding());
    }

    /**
     * @return array
     */
    public static function isBuildingDataProvider(): array
    {
        return [[true], [false]];
    }
}
