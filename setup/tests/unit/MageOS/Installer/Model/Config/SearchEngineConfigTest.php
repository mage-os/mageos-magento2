<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 */
declare(strict_types=1);

namespace MageOS\Installer\Test\Unit\MageOS\Installer\Model\Config;

use Laravel\Prompts\Prompt;
use MageOS\Installer\Model\Config\SearchEngineConfig;
use MageOS\Installer\Model\Detector\SearchEngineDetector;
use MageOS\Installer\Model\Validator\SearchEngineValidator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Unit tests for SearchEngineConfig
 *
 * Without a terminal, every prompt returns its default, so these tests check the defaults.
 */
class SearchEngineConfigTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Prompt::interactive(false);
        Prompt::setOutput(new BufferedOutput());
    }

    protected function tearDown(): void
    {
        Prompt::interactive(true);
        parent::tearDown();
    }

    public function testManualConfigurationDefaultsToOpenSearchWhenNothingIsDetected(): void
    {
        $config = $this->createConfig(null)->collect();

        $this->assertSame('opensearch', $config['engine']);
    }

    public function testUnsupportedEngineOnTheNetworkIsNotOfferedAsDetected(): void
    {
        $unsupported = ['host' => 'localhost', 'port' => 9200, 'version' => '7.17.9', 'engine' => null];

        $config = $this->createConfig($unsupported)->collect();

        $this->assertSame('opensearch', $config['engine']);
    }

    public function testDetectedElasticsearch8IsKept(): void
    {
        $detected = ['host' => 'es', 'port' => 9200, 'version' => '8.11.1', 'engine' => 'elasticsearch8'];

        $config = $this->createConfig($detected)->collect();

        $this->assertSame('elasticsearch8', $config['engine']);
        $this->assertSame('es', $config['host']);
    }

    /**
     * @param array|null $detected
     * @return SearchEngineConfig
     */
    private function createConfig(?array $detected): SearchEngineConfig
    {
        $detector = $this->createStub(SearchEngineDetector::class);
        $detector->method('detect')->willReturn($detected);
        $validator = $this->createStub(SearchEngineValidator::class);
        $validator->method('testConnection')->willReturn(['success' => true]);

        return new SearchEngineConfig($detector, $validator);
    }
}
