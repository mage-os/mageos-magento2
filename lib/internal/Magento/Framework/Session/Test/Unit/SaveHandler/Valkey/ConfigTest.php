<?php
/**
 * Copyright 2026 Mage-OS
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Session\Test\Unit\SaveHandler\Valkey;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\State;
use Magento\Framework\Session\SaveHandler\Valkey\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    /**
     * @var DeploymentConfig|MockObject
     */
    private $deploymentConfig;

    /**
     * @var State|Stub
     */
    private $appState;

    /**
     * @var Config
     */
    private $config;

    protected function setUp(): void
    {
        $this->deploymentConfig = $this->createMock(DeploymentConfig::class);
        $this->appState = $this->createStub(State::class);
        $this->config = new Config(
            $this->deploymentConfig,
            $this->appState,
            $this->createStub(ScopeConfigInterface::class)
        );
    }

    /**
     * Reads the paths that setup:config:set --session-save-valkey-* writes to app/etc/env.php
     *
     * @param string $getter
     * @param string $path
     */
    #[DataProvider('settingProvider')]
    public function testReadsTheValkeySessionSettings(string $getter, string $path): void
    {
        $this->deploymentConfig->expects($this->once())
            ->method('get')
            ->with($path)
            ->willReturn('value');

        $this->assertSame('value', $this->config->$getter());
    }

    public function testReadsTheBreakAfterSettingOfTheCurrentArea(): void
    {
        $this->appState->method('getAreaCode')->willReturn('adminhtml');
        $this->deploymentConfig->expects($this->once())
            ->method('get')
            ->with('session/valkey/break_after_adminhtml')
            ->willReturn('30');

        $this->assertSame('30', $this->config->getBreakAfter());
    }

    /**
     * @return array
     */
    public static function settingProvider(): array
    {
        return [
            ['getLogLevel', 'session/valkey/log_level'],
            ['getHost', 'session/valkey/host'],
            ['getPort', 'session/valkey/port'],
            ['getDatabase', 'session/valkey/database'],
            ['getPassword', 'session/valkey/password'],
            ['getTimeout', 'session/valkey/timeout'],
            ['getRetries', 'session/valkey/retries'],
            ['getPersistentIdentifier', 'session/valkey/persistent_identifier'],
            ['getCompressionThreshold', 'session/valkey/compression_threshold'],
            ['getCompressionLibrary', 'session/valkey/compression_library'],
            ['getMaxConcurrency', 'session/valkey/max_concurrency'],
            ['getMinLifetime', 'session/valkey/min_lifetime'],
            ['getDisableLocking', 'session/valkey/disable_locking'],
            ['getBotLifetime', 'session/valkey/bot_lifetime'],
            ['getBotFirstLifetime', 'session/valkey/bot_first_lifetime'],
            ['getFirstLifetime', 'session/valkey/first_lifetime'],
            ['getSentinelServers', 'session/valkey/sentinel_servers'],
            ['getSentinelMaster', 'session/valkey/sentinel_master'],
            ['getSentinelVerifyMaster', 'session/valkey/sentinel_verify_master'],
            ['getSentinelConnectRetries', 'session/valkey/sentinel_connect_retries'],
        ];
    }
}
