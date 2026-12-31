<?php
/**
 * Copyright 2026 Mage-OS
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Cache;

use Magento\Framework\Cache\Frontend\Adapter\OptimizedPredisClient;
use Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapters\RedisTagAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Predis\Client;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\Adapter\RedisAdapter;

/**
 * Exercises cache-key deletion and index cleanup against the same Redis server.
 */
class RedisTagAdapterCleanupTest extends TestCase
{
    /** @var Client */
    private Client $redis;

    /** @var array<string, int|string> */
    private array $connectionParams;

    /** @var RedisAdapter */
    private RedisAdapter $dataPool;

    /** @var string */
    private string $namespace;

    /** @var string */
    private string $id;

    /** @var string */
    private string $dataKey;

    /** @var string */
    private string $tagKey;

    /** @var string */
    private string $reverseKey;

    /** @var string[] Additional ids to remove from cache:all_ids after the test */
    private array $extraIds = [];

    /** @var string|null Redis ACL user to remove after the test */
    private ?string $aclUser = null;

    protected function setUp(): void
    {
        $port = (int)(getenv('MAGEOS_TEST_REDIS_PORT') ?: 6379);
        $this->connectionParams = ['host' => '127.0.0.1', 'port' => $port];
        if (getenv('MAGEOS_TEST_REDIS_USER')) {
            $this->connectionParams['username'] = getenv('MAGEOS_TEST_REDIS_USER');
            $this->connectionParams['password'] = getenv('MAGEOS_TEST_REDIS_PASSWORD') ?: '';
        }
        $this->redis = new Client($this->connectionParams);
        try {
            $this->redis->ping();
        } catch (\Exception $e) {
            $this->markTestSkipped('Redis is unavailable: ' . $e->getMessage());
        }

        $suffix = bin2hex(random_bytes(6));
        $this->namespace = 'rta_' . $suffix . '_';
        $this->id = 'rta_' . $suffix;
        $this->dataKey = $this->namespace . ':' . $this->id;
        $this->tagKey = 'cache:tags:' . $this->namespace . 'TAG';
        $this->reverseKey = 'cache:id_tags:' . $this->namespace . $this->id;

        $this->dataPool = new RedisAdapter($this->redis, $this->namespace);
        $item = $this->dataPool->getItem($this->id);
        $item->set('old');
        $this->dataPool->save($item);
        $this->redis->sadd($this->tagKey, $this->id);
        $this->redis->sadd($this->reverseKey, 'TAG');
        $this->redis->sadd('cache:all_ids', $this->id);
    }

    protected function tearDown(): void
    {
        if ($this->aclUser !== null) {
            $this->redis->executeRaw(['ACL', 'DELUSER', $this->aclUser]);
        }
        if (isset($this->id)) {
            $this->redis->srem('cache:all_ids', $this->id, ...$this->extraIds);
            $this->redis->del([$this->dataKey, $this->tagKey, $this->reverseKey]);
            foreach ($this->extraIds as $id) {
                $this->redis->del([$this->namespace . ':' . $id, 'cache:id_tags:' . $this->namespace . $id]);
            }
        }
    }

    public function testConcurrentResaveKeepsItsTagMembership(): void
    {
        $adapter = $this->createAdapter(function (array $ids): bool {
            $this->assertSame([$this->id], $ids);
            $this->dataPool->deleteItems($ids);
            $this->saveEntry($this->id);
            return true;
        });

        $this->assertTrue($adapter->deleteByIds([$this->id], ['TAG']));
        $this->assertEntryIsLiveAndIndexed();
    }

    #[DataProvider('clientProvider')]
    public function testResaveAfterIndexReadAbortsCleanupTransaction(string $client): void
    {
        $transactions = 0;
        $adapter = $this->createAdapter(
            fn (array $ids): bool => $this->dataPool->deleteItems($ids),
            $this->createClient($client, function () use (&$transactions): void {
                if ($transactions++ === 0) {
                    $this->saveEntry($this->id);
                }
            })
        );

        $this->assertTrue($adapter->deleteByIds([$this->id], ['TAG']));
        $this->assertSame(1, $transactions);
        $this->assertEntryIsLiveAndIndexed();
    }

    /**
     * An entry that is saved again during every attempt must not keep the deleted entries
     * next to it, or in later chunks, in the index.
     */
    #[DataProvider('clientProvider')]
    public function testBusyEntryDoesNotKeepDeletedEntriesIndexed(string $client): void
    {
        $this->extraIds = array_map(fn (int $i): string => $this->id . '_' . $i, range(1, 1249));
        $this->indexDeletedEntries($this->extraIds);
        $adapter = $this->createAdapter(
            fn (array $ids): bool => $this->dataPool->deleteItems($ids),
            $this->createClient($client, fn () => $this->saveEntry($this->id))
        );

        $this->assertTrue($adapter->deleteByIds([$this->id, ...$this->extraIds], ['TAG']));
        $this->assertSame([$this->id], $this->redis->smembers($this->tagKey));
        $this->assertEntryIsLiveAndIndexed();
        foreach ($this->extraIds as $id) {
            $this->assertSame(0, $this->redis->sismember('cache:all_ids', $id));
            $this->assertSame(0, $this->redis->exists('cache:id_tags:' . $this->namespace . $id));
        }
    }

    /**
     * Saves of different entries can each abort a transaction. None of them may keep the
     * deleted entries indexed.
     */
    #[DataProvider('clientProvider')]
    public function testSavesOfDifferentEntriesDoNotKeepDeletedEntriesIndexed(string $client): void
    {
        $this->extraIds = array_map(fn (int $i): string => $this->id . '_' . $i, range(1, 149));
        $this->indexDeletedEntries($this->extraIds);
        $toSave = array_slice($this->extraIds, 0, 5);
        $adapter = $this->createAdapter(
            fn (array $ids): bool => $this->dataPool->deleteItems($ids),
            $this->createClient($client, function () use (&$toSave): void {
                if ($toSave) {
                    $this->saveEntry(array_shift($toSave));
                }
            })
        );

        $this->assertTrue($adapter->deleteByIds([$this->id, ...$this->extraIds], ['TAG']));
        $this->assertSame([], $toSave);
        $this->assertEqualsCanonicalizing(
            array_slice($this->extraIds, 0, 5),
            $this->redis->smembers($this->tagKey)
        );
    }

    /**
     * One unreadable reverse index must not keep the other entries of its chunk indexed.
     */
    #[DataProvider('clientProvider')]
    public function testMalformedReverseIndexDoesNotKeepOtherEntriesIndexed(string $client): void
    {
        $this->extraIds = [$this->id . '_1', $this->id . '_2'];
        $this->indexDeletedEntries($this->extraIds);
        $this->redis->set($this->reverseKey, 'not a set');
        $adapter = $this->createAdapter(
            fn (array $ids): bool => $this->dataPool->deleteItems($ids),
            $this->createClient($client)
        );

        $this->assertFalse($adapter->deleteByIds([$this->id, ...$this->extraIds], ['TAG']));
        $this->assertSame([$this->id], $this->redis->smembers($this->tagKey));
    }

    /**
     * A rejected command must be reported, and must not leave replies behind on the
     * connection: the next cache reads would receive them instead of their own data.
     */
    #[DataProvider('rejectedCommandProvider')]
    public function testRejectedCommandIsReportedAndKeepsConnectionUsable(string $client, string $command): void
    {
        $adapter = $this->createAdapter(
            fn (array $ids): bool => $this->dataPool->deleteItems($ids),
            $redis = $this->createClient($client, null, $command)
        );

        try {
            $result = $adapter->deleteByIds([$this->id], ['TAG', 'OTHER']);
        } catch (\RedisException $e) {
            $result = false;
        }

        $this->assertFalse($result);
        $this->redis->set($this->dataKey, 'data');
        foreach (range(1, 3) as $read) {
            $this->assertSame('data', $redis->get($this->dataKey), 'Read ' . $read);
        }
        if ($command !== 'multi') {
            $this->assertSame(1, $this->redis->sismember($this->tagKey, $this->id));
            $this->assertSame(1, $this->redis->sismember($this->reverseKey, 'TAG'));
        }
    }

    /**
     * @return array<string, string[]>
     */
    public static function rejectedCommandProvider(): array
    {
        $cases = [];
        foreach (['predis', 'phpredis'] as $client) {
            foreach (['watch', 'exists', 'smembers', 'multi', 'srem', 'exec'] as $command) {
                $cases[$client . ' ' . $command] = [$client, $command];
            }
        }

        return $cases;
    }

    #[DataProvider('clientProvider')]
    public function testNumericIdIsRemovedFromIndices(string $client): void
    {
        $id = (string)random_int(1000000000, 9999999999);
        $this->extraIds = [$id];
        $this->indexDeletedEntries([$id]);
        $adapter = $this->createAdapter(
            fn (array $ids): bool => $this->dataPool->deleteItems($ids),
            $this->createClient($client)
        );

        $this->assertTrue($adapter->deleteByIds([$id], ['TAG']));
        $this->assertSame(0, $this->redis->sismember($this->tagKey, $id));
        $this->assertSame(0, $this->redis->sismember('cache:all_ids', $id));
        $this->assertSame(0, $this->redis->exists('cache:id_tags:' . $this->namespace . $id));
    }

    /**
     * @return array<string, string[]>
     */
    public static function clientProvider(): array
    {
        return ['Predis' => ['predis'], 'phpredis' => ['phpredis']];
    }

    public function testFailedDeletionKeepsLiveEntryIndexed(): void
    {
        $adapter = $this->createAdapter(function (): bool {
            return false;
        });

        $this->assertFalse($adapter->deleteByIds([$this->id], ['TAG']));
        $this->assertSame('old', $this->dataPool->getItem($this->id)->get());
        $this->assertSame(1, $this->redis->sismember($this->tagKey, $this->id));
        $this->assertSame(1, $this->redis->sismember($this->reverseKey, 'TAG'));
        $this->assertSame(1, $this->redis->sismember('cache:all_ids', $this->id));
    }

    public function testDeletedEntryWithoutReverseIndexIsSweptFromSourceTag(): void
    {
        $this->redis->del($this->reverseKey);
        $adapter = $this->createAdapter(function (array $ids): bool {
            return $this->dataPool->deleteItems($ids);
        });

        $this->assertTrue($adapter->deleteByIds([$this->id], ['TAG']));
        $this->assertSame(0, $this->redis->sismember($this->tagKey, $this->id));
        $this->assertSame(0, $this->redis->sismember('cache:all_ids', $this->id));
    }

    /**
     * Save an entry through the production save path, as another process would.
     */
    private function saveEntry(string $id): void
    {
        $item = $this->dataPool->getItem($id);
        $item->set('new');
        $this->dataPool->save($item);
        $this->createAdapter(static fn (): bool => true)->onSave($id, ['TAG']);
    }

    private function assertEntryIsLiveAndIndexed(): void
    {
        $this->assertSame('new', $this->dataPool->getItem($this->id)->get());
        $this->assertSame(1, $this->redis->sismember($this->tagKey, $this->id));
        $this->assertSame(1, $this->redis->sismember($this->reverseKey, 'TAG'));
        $this->assertSame(1, $this->redis->sismember('cache:all_ids', $this->id));
    }

    /**
     * Index entries whose data key does not exist, as after a successful deletion.
     *
     * @param string[] $ids
     */
    private function indexDeletedEntries(array $ids): void
    {
        $pipeline = $this->redis->pipeline();
        foreach ($ids as $id) {
            $pipeline->sadd($this->tagKey, $id);
            $pipeline->sadd('cache:id_tags:' . $this->namespace . $id, 'TAG');
            $pipeline->sadd('cache:all_ids', $id);
        }
        $pipeline->execute();
    }

    /**
     * Create the adapter's own connection, configured as in SymfonyAdapterProvider.
     *
     * @param string $type
     * @param callable|null $beforeTransaction Runs after the index read, before each transaction
     * @param string|null $rejectedCommand Command that Redis refuses on this connection
     */
    private function createClient(
        string $type,
        ?callable $beforeTransaction = null,
        ?string $rejectedCommand = null
    ): OptimizedPredisClient|\Redis {
        if ($type === 'phpredis' && !extension_loaded('redis')) {
            $this->markTestSkipped('The redis extension is not installed.');
        }
        $params = $this->connectionParams;
        if ($rejectedCommand !== null) {
            $this->aclUser = $this->id;
            $params['username'] = $this->aclUser;
            $params['password'] = 'test';
            $this->redis->executeRaw(
                ['ACL', 'SETUSER', $this->aclUser, 'on', '>test', '~*', '+@all', '-' . $rejectedCommand],
                $error
            );
            if ($error) {
                $this->markTestSkipped('Redis ACL users cannot be created.');
            }
        }
        $beforeTransaction ??= static function (): void {
        };

        return $type === 'predis'
            ? $this->createPredisClient($params, $beforeTransaction)
            : $this->createPhpRedisClient($params, $beforeTransaction);
    }

    private function createPredisClient(array $params, callable $beforeTransaction): OptimizedPredisClient
    {
        return new class ($params, $beforeTransaction) extends OptimizedPredisClient {
            /** @var callable */
            private $beforeTransaction;

            public function __construct(array $params, callable $beforeTransaction)
            {
                parent::__construct($params, ['exceptions' => false]);
                $this->beforeTransaction = $beforeTransaction;
            }

            public function createCommand($commandID, $arguments = [])
            {
                if (strtolower($commandID) === 'multi') {
                    ($this->beforeTransaction)();
                }
                return parent::createCommand($commandID, $arguments);
            }
        };
    }

    private function createPhpRedisClient(array $params, callable $beforeTransaction): \Redis
    {
        $redis = new class ($beforeTransaction) extends \Redis {
            /** @var callable */
            private $beforeTransaction;

            public function __construct(callable $beforeTransaction)
            {
                parent::__construct();
                $this->beforeTransaction = $beforeTransaction;
            }

            public function rawCommand(string $command, mixed ...$args): mixed
            {
                if ($command === 'MULTI') {
                    ($this->beforeTransaction)();
                }
                return parent::rawCommand($command, ...$args);
            }
        };
        $redis->connect($params['host'], $params['port']);
        if (isset($params['username'])) {
            $redis->auth([$params['username'], $params['password']]);
        }

        return $redis;
    }

    private function createAdapter(callable $deleteItems, Client|\Redis|null $redis = null): RedisTagAdapter
    {
        $pool = $this->createStub(CacheItemPoolInterface::class);
        $pool->method('deleteItems')->willReturnCallback($deleteItems);
        $adapter = (new \ReflectionClass(RedisTagAdapter::class))->newInstanceWithoutConstructor();
        $properties = [
            'redis' => $redis ?? $this->redis,
            'namespace' => $this->namespace,
            'cachePool' => $pool,
            'useLua' => false,
        ];
        foreach ($properties as $key => $value) {
            (new \ReflectionProperty(RedisTagAdapter::class, $key))->setValue($adapter, $value);
        }

        return $adapter;
    }
}
