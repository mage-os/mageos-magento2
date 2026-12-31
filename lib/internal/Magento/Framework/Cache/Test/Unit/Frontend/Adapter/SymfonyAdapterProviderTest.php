<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Cache\Test\Unit\Frontend\Adapter;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapterProvider;
use Magento\Framework\Filesystem;
use Magento\Framework\Serialize\Serializer\Serialize;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Adapter\MemcachedAdapter;

/**
 * Unit test for SymfonyAdapterProvider connection configuration
 */
class SymfonyAdapterProviderTest extends TestCase
{
    /**
     * @var SymfonyAdapterProvider
     */
    private SymfonyAdapterProvider $provider;

    /**
     * Set up test environment
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->provider = new SymfonyAdapterProvider(
            $this->createStub(Filesystem::class),
            $this->createStub(ResourceConnection::class),
            $this->createStub(Serialize::class)
        );
    }

    /**
     * The previous Memcached backend reads named keys. They must not silently select localhost.
     *
     * @param array $options
     * @param array $expected
     */
    #[DataProvider('memcachedServersDataProvider')]
    public function testGetMemcachedServers(array $options, array $expected): void
    {
        self::assertSame($expected, $this->invokePrivateMethod('getMemcachedServers', [$options]));
    }

    /**
     * @return array
     */
    public static function memcachedServersDataProvider(): array
    {
        $expected = [['cache-a', 11311], ['cache-b', 11211]];
        return [
            'default' => [[], [['127.0.0.1', 11211]]],
            'server and port' => [['server' => 'cache-a', 'port' => 11311], [['cache-a', 11311]]],
            'host' => [['host' => 'cache-a'], [['cache-a', 11211]]],
            'positional' => [['servers' => [['cache-a', 11311], ['cache-b']]], $expected],
            'named' => [['servers' => [['host' => 'cache-a', 'port' => 11311], ['host' => 'cache-b']]], $expected],
            'weights' => [
                ['servers' => [['host' => 'cache-a', 'port' => 11311, 'weight' => 3], ['cache-b', 11211, 1]]],
                [['cache-a', 11311, 3], ['cache-b', 11211, 1]]
            ]
        ];
    }

    /**
     * A shared store must not silently become files on each web node
     *
     * @param string $slowBackend
     * @param string $expected
     */
    #[DataProvider('slowBackendDataProvider')]
    public function testTwoLevelAdapterUsesConfiguredSlowBackend(string $slowBackend, string $expected): void
    {
        if ($expected === MemcachedAdapter::class && !MemcachedAdapter::isSupported()) {
            self::markTestSkipped('The Memcached extension is not available.');
        }
        $files = ['cache_dir' => sys_get_temp_dir() . '/two_level_slow_backend'];
        $adapter = $this->invokePrivateMethod('createTwoLevelAdapter', [
            ['fast_backend_options' => $files, 'slow_backend' => $slowBackend, 'slow_backend_options' => $files],
            'test',
            600
        ]);

        $slow = (new \ReflectionProperty($adapter, 'tags'))->getValue($adapter);
        self::assertInstanceOf($expected, $slow);
        $chain = (new \ReflectionProperty($adapter, 'pool'))->getValue($adapter);
        $levels = (new \ReflectionProperty($chain, 'adapters'))->getValue($chain);
        self::assertSame($slow, end($levels));
    }

    /**
     * @return array
     */
    public static function slowBackendDataProvider(): array
    {
        return [
            'file' => ['file', FilesystemAdapter::class],
            'memcached' => ['memcached', MemcachedAdapter::class],
            'libmemcached' => ['Libmemcached', MemcachedAdapter::class],
        ];
    }

    /**
     * Test base DSN construction for TCP hosts and unix socket paths
     *
     * @param string $host
     * @param int $port
     * @param int $database
     * @param string|null $password
     * @param string $expectedDsn
     */
    #[DataProvider('redisBaseDsnDataProvider')]
    public function testBuildRedisBaseDsn(
        string $host,
        int $port,
        int $database,
        ?string $password,
        string $expectedDsn,
    ): void {
        $dsn = $this->invokePrivateMethod(
            'buildRedisBaseDsn',
            [$host, $port, $database, $password]
        );

        $this->assertSame($expectedDsn, $dsn);
    }

    /**
     * Data provider for testBuildRedisBaseDsn
     *
     * @return array
     */
    public static function redisBaseDsnDataProvider(): array
    {
        return [
            'tcp host without auth' => [
                '127.0.0.1',
                6379,
                2,
                null,
                'redis://127.0.0.1:6379/2',
            ],
            'tcp host with auth' => [
                'redis.internal',
                6380,
                1,
                'secret',
                'redis://secret@redis.internal:6380/1',
            ],
            'tcp host with empty password' => [
                '127.0.0.1',
                6379,
                0,
                '',
                'redis://127.0.0.1:6379/0',
            ],
            'password with reserved characters is url-encoded' => [
                '127.0.0.1',
                6379,
                0,
                'p@ss:w/rd 1',
                'redis://p%40ss%3Aw%2Frd%201@127.0.0.1:6379/0',
            ],
            'unix socket without auth' => [
                '/var/run/redis/redis.sock',
                0,
                1,
                null,
                'redis:///var/run/redis/redis.sock/1',
            ],
            'unix socket with auth' => [
                '/var/run/redis/redis.sock',
                0,
                3,
                'secret',
                'redis://secret@/var/run/redis/redis.sock/3',
            ],
            'unix socket ignores configured port' => [
                '/var/run/redis-multi.redis/redis.sock',
                6379,
                0,
                null,
                'redis:///var/run/redis-multi.redis/redis.sock/0',
            ],
        ];
    }

    /**
     * Test Predis connection parameters for TCP hosts and unix socket paths
     *
     * @param string $host
     * @param int $port
     * @param int $database
     * @param string|null $password
     * @param array $expectedParams
     */
    #[DataProvider('predisConnectionParametersDataProvider')]
    public function testBuildPredisConnectionParameters(
        string $host,
        int $port,
        int $database,
        ?string $password,
        array $expectedParams,
    ): void {
        $params = $this->invokePrivateMethod(
            'buildPredisConnectionParameters',
            [$host, $port, $database, $password]
        );

        $this->assertSame($expectedParams, $params);
    }

    /**
     * Data provider for testBuildPredisConnectionParameters
     *
     * @return array
     */
    public static function predisConnectionParametersDataProvider(): array
    {
        return [
            'tcp host without auth' => [
                '127.0.0.1',
                6379,
                2,
                null,
                [
                    'scheme' => 'tcp',
                    'host' => '127.0.0.1',
                    'port' => 6379,
                    'database' => 2,
                ],
            ],
            'tcp host with auth' => [
                'redis.internal',
                6380,
                1,
                'secret',
                [
                    'scheme' => 'tcp',
                    'host' => 'redis.internal',
                    'port' => 6380,
                    'database' => 1,
                    'password' => 'secret',
                ],
            ],
            'unix socket without auth' => [
                '/var/run/redis/redis.sock',
                0,
                1,
                null,
                [
                    'scheme' => 'unix',
                    'path' => '/var/run/redis/redis.sock',
                    'database' => 1,
                ],
            ],
            'unix socket with auth' => [
                '/var/run/redis/redis.sock',
                0,
                0,
                'secret',
                [
                    'scheme' => 'unix',
                    'path' => '/var/run/redis/redis.sock',
                    'database' => 0,
                    'password' => 'secret',
                ],
            ],
        ];
    }

    /**
     * Invoke a private method on the provider under test
     *
     * @param string $methodName
     * @param array $arguments
     * @return mixed
     */
    private function invokePrivateMethod(string $methodName, array $arguments): mixed
    {
        $method = new \ReflectionMethod($this->provider, $methodName);

        return $method->invokeArgs($this->provider, $arguments);
    }
}
