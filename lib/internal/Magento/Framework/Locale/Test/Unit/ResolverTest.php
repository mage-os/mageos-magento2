<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Locale\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Locale\Resolver;
use PHPUnit\Framework\TestCase;

class ResolverTest extends TestCase
{
    /**
     * The resolver must be creatable while there is no store data, for example before setup:install.
     */
    public function testConstructorDoesNotReadStoreConfiguration(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->never())->method('getValue');

        $this->createResolver($scopeConfig);
    }

    /**
     * The configured locale is read when it's first needed, and only once.
     */
    public function testGetLocaleReadsStoreConfigurationOnFirstUse(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('getValue')
            ->with('general/locale/code', 'store')
            ->willReturn('de_DE');

        $resolver = $this->createResolver($scopeConfig);

        $this->assertSame('de_DE', $resolver->getLocale());
        $this->assertSame('de_DE', $resolver->getLocale());
    }

    /**
     * A locale passed to the constructor is used without reading the configuration.
     */
    public function testLocaleFromConstructorIsUsed(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->never())->method('getValue');

        $this->assertSame('fr_FR', $this->createResolver($scopeConfig, 'fr_FR')->getLocale());
    }

    /**
     * Reverting an emulation restores the configured locale, even if it wasn't read before the emulation.
     */
    public function testRevertRestoresConfiguredLocale(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            fn (string $path, string $scopeType, $scopeCode = null) => $scopeCode === 2 ? 'fr_FR' : 'de_DE'
        );
        $resolver = $this->createResolver($scopeConfig);

        $this->assertSame('fr_FR', $resolver->emulate(2));
        $this->assertSame('de_DE', $resolver->revert());
        $this->assertSame('de_DE', $resolver->getLocale());
    }

    /**
     * After a reset, the next request must not get the locale of the previous one.
     */
    public function testResetStateReadsLocaleAgain(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnOnConsecutiveCalls('de_DE', 'fr_FR');
        $resolver = $this->createResolver($scopeConfig);

        $this->assertSame('de_DE', $resolver->getLocale());
        $resolver->_resetState();
        $this->assertSame('fr_FR', $resolver->getLocale());
    }

    /**
     * Create the resolver with an available database
     *
     * @param ScopeConfigInterface $scopeConfig
     * @param string|null $locale
     * @return Resolver
     */
    private function createResolver(ScopeConfigInterface $scopeConfig, ?string $locale = null): Resolver
    {
        $deploymentConfig = $this->createStub(DeploymentConfig::class);
        $deploymentConfig->method('isAvailable')->willReturn(true);
        $deploymentConfig->method('isDbAvailable')->willReturn(true);

        return new Resolver($scopeConfig, 'general/locale/code', 'store', $locale, $deploymentConfig);
    }
}
