<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 */
declare(strict_types=1);

namespace MageOS\Installer\Test\Unit\MageOS\Installer\Model\Theme;

use MageOS\Installer\Model\Theme\ThemeRegistry;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ThemeRegistry
 */
class ThemeRegistryTest extends TestCase
{
    public function testThemePathsMatchTheThemeTable(): void
    {
        $registry = new ThemeRegistry();

        $this->assertSame('Hyva/default', $registry->getThemePath(ThemeRegistry::THEME_HYVA));
        $this->assertSame('Magento/luma', $registry->getThemePath(ThemeRegistry::THEME_LUMA));
    }

    public function testUnknownThemeHasNoPath(): void
    {
        $this->assertNull((new ThemeRegistry())->getThemePath('unknown'));
    }
}
