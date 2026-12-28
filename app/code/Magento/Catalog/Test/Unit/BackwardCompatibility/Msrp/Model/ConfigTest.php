<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\BackwardCompatibility\Msrp\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Module\Manager;
use Magento\Msrp\Model\Config;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * An old store setting cannot re-enable an unavailable price renderer.
 */
class ConfigTest extends TestCase
{
    public function testDisabledModule(): void
    {
        $scope = $this->createMock(ScopeConfigInterface::class);
        $scope->expects(self::never())->method('isSetFlag');
        $manager = $this->createMock(Manager::class);
        $manager->expects(self::once())->method('isEnabled')->with('Magento_Msrp')->willReturn(false);
        $config = new Config(
            $scope,
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(Escaper::class),
            $manager
        );
        self::assertFalse($config->isEnabled());
    }

    public function testEnabledModuleKeepsStoreScope(): void
    {
        $scope = $this->createMock(ScopeConfigInterface::class);
        $scope->expects(self::once())->method('isSetFlag')
            ->with(Config::XML_PATH_MSRP_ENABLED, ScopeInterface::SCOPE_STORE, 8)
            ->willReturn(true);
        $manager = $this->createStub(Manager::class);
        $manager->method('isEnabled')->willReturn(true);
        $config = new Config(
            $scope,
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(Escaper::class),
            $manager
        );
        self::assertTrue($config->setStoreId(8)->isEnabled());
    }
}
