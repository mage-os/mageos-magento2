<?php
/**
 * Copyright 2026 Mage-OS
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Session;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Session\SaveHandler\Redis;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;
use PHPUnit\Framework\TestCase;

/**
 * The session save methods that setup:config:set --session-save offers get a handler with their own settings.
 */
class SaveHandlerFactoryTest extends TestCase
{
    /**
     * @var ObjectManager
     */
    private $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $deploymentConfig = $this->createStub(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturnMap(
            [
                ['session/redis/host', null, 'redis.example'],
                ['session/redis/database', null, '2'],
                ['session/valkey/host', null, 'valkey.example'],
                ['session/valkey/database', null, '3'],
            ]
        );
        $this->objectManager->addSharedInstance($deploymentConfig, DeploymentConfig::class);
        $this->removeSessionConfigs();
    }

    protected function tearDown(): void
    {
        $this->objectManager->removeSharedInstance(DeploymentConfig::class);
        $this->removeSessionConfigs();
    }

    public function testValkeyStoresSessionsThroughTheRedisHandlerWithTheValkeySettings(): void
    {
        $config = $this->getHandlerConfig('valkey');

        $this->assertSame('valkey.example', $config->getHost());
        $this->assertSame('3', $config->getDatabase());
    }

    public function testRedisKeepsTheRedisSettings(): void
    {
        $config = $this->getHandlerConfig('redis');

        $this->assertSame('redis.example', $config->getHost());
        $this->assertSame('2', $config->getDatabase());
    }

    /**
     * @param string $saveMethod
     * @return \Cm\RedisSession\Handler\ConfigInterface
     */
    private function getHandlerConfig(string $saveMethod): \Cm\RedisSession\Handler\ConfigInterface
    {
        $handler = $this->objectManager->create(SaveHandlerFactory::class)->create($saveMethod);
        $this->assertInstanceOf(Redis::class, $handler, 'Sessions would end up in PHP\'s default storage.');

        return (new \ReflectionProperty(Redis::class, 'config'))->getValue($handler);
    }

    /**
     * Drop shared settings objects, so that the next ones read the deployment configuration of this test
     *
     * @return void
     */
    private function removeSessionConfigs(): void
    {
        $this->objectManager->removeSharedInstance(Redis\Config::class);
        $this->objectManager->removeSharedInstance(SaveHandler\Valkey\Config::class);
        $this->objectManager->removeSharedInstance(\Cm\RedisSession\Handler\ConfigInterface::class);
    }
}
