<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\PageCache\Test\Unit\Model\Varnish;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Filesystem\Directory\ReadFactory;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Framework\Module\Dir\Reader;
use Magento\PageCache\Model\Varnish\SoftRefreshVcl;
use Magento\PageCache\Model\Varnish\VclGenerator;
use Magento\PageCache\Model\VclTemplateLocatorInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Generate the VCL from the original templates
 */
class SoftRefreshVclTest extends TestCase
{
    private const ETC = __DIR__ . '/../../../../etc/';

    /**
     * @param int $version
     */
    #[DataProvider('getVersions')]
    public function testVclDoesNotNeedTheModuleByDefault(int $version): void
    {
        $vcl = $this->generate($version, null, 3600);

        $this->assertStringNotContainsString('xkey', $vcl);
        $this->assertStringNotContainsString('{{', $vcl);
        $this->assertStringContainsString("}\n\nsub vcl_recv {", $vcl);
        $this->assertStringContainsString('obj.ttl + 3600s > 0s', $vcl);
    }

    /**
     * @param int $version
     */
    #[DataProvider('getVersions')]
    public function testVclSupportsSoftRefresh(int $version): void
    {
        $vcl = $this->generate($version, true, 3600);

        $this->assertStringNotContainsString('{{', $vcl);
        $this->assertSame(1, substr_count($vcl, 'import xkey;'));
        $this->assertLessThan(strpos($vcl, 'import xkey;'), strpos($vcl, 'acl purge {'));
        $this->assertLessThan(
            strpos($vcl, 'X-Magento-Tags-Pattern or X-Pool header required'),
            strpos($vcl, 'xkey.softpurge("magento")')
        );
        $this->assertStringContainsString('obj.ttl + 300s > 0s', $vcl);
    }

    /**
     * @return array
     */
    public static function getVersions(): array
    {
        return [[6], [7]];
    }

    public function testShorterGracePeriodIsKept(): void
    {
        $this->assertStringContainsString('obj.ttl + 60s > 0s', $this->generate(7, true, 60));
    }

    public function testCustomTemplateIsNotChanged(): void
    {
        $this->assertSame('ttl 3600', $this->generate(7, true, 3600, 'ttl /* {{ grace_period }} */'));
    }

    /**
     * @param int $version
     * @param bool|null $setting
     * @param int $gracePeriod
     * @param string|null $template
     * @return string
     */
    private function generate(int $version, ?bool $setting, int $gracePeriod, ?string $template = null): string
    {
        $deploymentConfig = $this->createStub(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturnMap([['cache/soft_refresh', null, $setting]]);
        $directory = $this->createStub(ReadInterface::class);
        $directory->method('readFile')->willReturnCallback(
            static fn (string $file): string => file_get_contents(self::ETC . $file)
        );
        $readFactory = $this->createStub(ReadFactory::class);
        $readFactory->method('create')->willReturn($directory);
        $locator = $this->createStub(VclTemplateLocatorInterface::class);
        $locator->method('getTemplate')->willReturn($template ?? file_get_contents(self::ETC . "varnish$version.vcl"));

        $generator = new VclGenerator(
            $locator,
            'web',
            80,
            ['localhost'],
            $gracePeriod,
            'X-Forwarded-Proto',
            [],
            new SoftRefreshVcl($deploymentConfig, $this->createStub(Reader::class), $readFactory)
        );
        return $generator->generateVcl($version);
    }
}
