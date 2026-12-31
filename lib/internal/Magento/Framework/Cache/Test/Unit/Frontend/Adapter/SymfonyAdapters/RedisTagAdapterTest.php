<?php
/**
 * Copyright 2026 Mage-OS
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Cache\Test\Unit\Frontend\Adapter\SymfonyAdapters;

use Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapters\RedisTagAdapter;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Predis\Client as PredisClient;
use Psr\Cache\CacheItemPoolInterface;

require_once __DIR__ . '/RedisTagAdapterTestClient.php';
require_once __DIR__ . '/RedisTagAdapterTestPipeline.php';

/**
 * Unit test for RedisTagAdapter index maintenance / leak fixes.
 *
 * The adapter extracts a real Redis client from the Symfony pool in its constructor,
 * so we instantiate it without the constructor and inject a Predis-shaped test double.
 * This exercises the Predis code paths without requiring the redis extension.
 */
class RedisTagAdapterTest extends TestCase
{
    private const NS = '4e0_';

    /**
     * @var CacheItemPoolInterface|Stub
     */
    private $cachePoolMock;

    /**
     * Predis test double recording every command as [method, args]. Public props:
     * ->commands (log), ->sets (SMEMBERS source).
     *
     * @var PredisClient
     */
    private PredisClient $redis;

    /**
     * @var RedisTagAdapter
     */
    private RedisTagAdapter $adapter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cachePoolMock = $this->createStub(CacheItemPoolInterface::class);
        $this->redis = $this->createRedisDouble();

        $this->adapter = (new \ReflectionClass(RedisTagAdapter::class))->newInstanceWithoutConstructor();
        $this->setPrivate('cachePool', $this->cachePoolMock);
        $this->setPrivate('namespace', self::NS);
        $this->setPrivate('redis', $this->redis);
        $this->setPrivate('useLua', false);
        $this->setPrivate('useLuaOnGc', false);
        $this->setPrivate('luaHelper', null);
    }

    public function testDeleteByIdsWatchesDataKeysBeforeCleaningIndices(): void
    {
        $this->cachePoolMock->method('deleteItems')->willReturn(true);

        $this->adapter->deleteByIds(['ID1', 'ID2']);

        $this->assertCommand('watch', ['4e0_:ID1', '4e0_:ID2']);
        $this->assertCommand('srem', ['cache:all_ids', 'ID1', 'ID2']);
        $this->assertSame([], $this->redis->rawCommands);
    }

    /**
     * Every directly sent command waits for its own reply, so the number of round trips may
     * depend on the number of chunks only, never on the number of ids or tags.
     */
    public function testDeleteByIdsSendsIndexCleanupInPipelines(): void
    {
        $tags = array_map(static fn (int $i): string => 'TAG' . $i, range(1, 10));
        $ids = array_map(static fn (int $i): string => 'ID' . $i, range(1, 1250));
        foreach ($ids as $id) {
            $this->redis->sets['cache:id_tags:4e0_' . $id] = $tags;
        }
        $this->cachePoolMock->method('deleteItems')->willReturn(true);

        $this->assertTrue($this->adapter->deleteByIds($ids, ['TAG1', 'SOURCE']));

        // Three chunks, each read in one pipeline and cleaned in another
        $this->assertSame([], $this->redis->directCommands);
        $this->assertSame(6, $this->redis->pipelineCount);
        $lastChunk = array_slice($ids, 1000);
        foreach ([...$tags, 'SOURCE'] as $tag) {
            $this->assertCommand('srem', ['cache:tags:4e0_' . $tag, ...$lastChunk]);
        }
        $this->assertCommand('srem', ['cache:all_ids', ...$lastChunk]);
        $this->assertCommand(
            'del',
            [array_map(static fn (string $id): string => 'cache:id_tags:4e0_' . $id, $lastChunk)]
        );
    }

    /**
     * PHP turns numeric string array keys into integers, which strict types then reject.
     */
    public function testDeleteByIdsHandlesNumericIdsAndTags(): void
    {
        $this->redis->sets['cache:id_tags:4e0_42'] = ['7'];
        $this->cachePoolMock->method('deleteItems')->willReturn(true);

        $this->assertTrue($this->adapter->deleteByIds(['42']));

        $this->assertCommand('srem', ['cache:tags:4e0_7', '42']);
        $this->assertCommand('srem', ['cache:all_ids', '42']);
        $this->assertCommand('del', [['cache:id_tags:4e0_42']]);
    }

    public function testDeleteByIdsEmptyIsNoop(): void
    {
        $this->assertTrue($this->adapter->deleteByIds([]));
        $this->assertSame([], $this->redis->commands);
        $this->assertSame([], $this->redis->rawCommands);
    }

    public function testDeleteByIdsUsesUnprefixedDataKeyWithoutNamespace(): void
    {
        $this->setPrivate('namespace', '');
        $this->cachePoolMock->method('deleteItems')->willReturn(true);

        $this->adapter->deleteByIds(['ID1']);

        $this->assertCommand('watch', ['ID1']);
    }

    public function testDeleteByIdsReportsCleanupConflictAfterRetries(): void
    {
        $this->cachePoolMock->method('deleteItems')->willReturn(true);
        $this->redis->contendedKeys = ['4e0_:ID1'];

        $this->assertFalse($this->adapter->deleteByIds(['ID1']));
        $this->assertCount(3, array_filter(
            $this->redis->commands,
            static fn (array $command): bool => $command[0] === 'watch'
        ));
    }

    /**
     * The data of all ids is already deleted when cleanup starts, so an id that conflicts on
     * every attempt must not leave any other id behind, in its own chunk or in later ones.
     */
    public function testDeleteByIdsCleansAllOtherIdsDespitePermanentConflict(): void
    {
        $ids = array_map(static fn (int $i): string => 'ID' . $i, range(1, 1250));
        $this->cachePoolMock->method('deleteItems')->willReturn(true);
        $this->redis->contendedKeys = ['4e0_:ID5'];

        $this->assertFalse($this->adapter->deleteByIds($ids));

        $cleaned = [];
        foreach ($this->redis->committed as [$method, $args]) {
            if ($method === 'srem' && $args[0] === 'cache:all_ids') {
                array_push($cleaned, ...array_slice($args, 1));
            }
        }
        $this->assertEqualsCanonicalizing(array_values(array_diff($ids, ['ID5'])), $cleaned);
    }

    /**
     * onSave() must EXPIRE the reverse index when a lifetime is given, so it can't outlive
     * its data key and leak on passive expiry.
     */
    public function testOnSaveSetsReverseIndexTtlWhenLifetimeGiven(): void
    {
        $this->adapter->onSave('ID1', ['BLOCK_HTML'], 60);

        $this->assertCommand('sadd', ['cache:all_ids', 'ID1']);
        $this->assertCommand('sadd', ['cache:tags:4e0_BLOCK_HTML', 'ID1']);
        $this->assertCommand('del', ['cache:id_tags:4e0_ID1']);
        $this->assertCommand('sadd', ['cache:id_tags:4e0_ID1', 'BLOCK_HTML']);
        // lifetime 60 + ID_TAGS_TTL_BUFFER (3600)
        $this->assertCommand('expire', ['cache:id_tags:4e0_ID1', 3660]);
    }

    /**
     * Without a lifetime the reverse index stays persistent (matching a persistent data key):
     * no EXPIRE is issued. This preserves the pre-fix behavior for un-lifetimed entries.
     */
    public function testOnSaveDoesNotSetTtlWhenLifetimeNull(): void
    {
        $this->adapter->onSave('ID1', ['BLOCK_HTML']);

        $this->assertNoCommand('expire');
    }

    public function testOnSaveDoesNotSetTtlWhenLifetimeZero(): void
    {
        $this->adapter->onSave('ID1', ['BLOCK_HTML'], 0);

        $this->assertNoCommand('expire');
    }

    /**
     * Tag invalidation must SREM the fetched ids from the source tag sets directly, so
     * stale members whose reverse index already expired are still swept from the sets.
     */
    public function testCleanMatchingAnyTagsSweepsStaleIdsFromTagSets(): void
    {
        // STALE has no reverse index (it expired), so cleanupIndicesForIds() alone
        // could not remove it from the MAGE tag set.
        $this->redis->sets['cache:tags:4e0_MAGE'] = ['LIVE', 'STALE'];
        $this->redis->sets['cache:id_tags:4e0_LIVE'] = ['MAGE'];

        $this->cachePoolMock->method('deleteItems')->willReturn(true);

        $this->assertTrue($this->adapter->cleanMatchingAnyTags(['MAGE']));

        $this->assertCommand('srem', ['cache:tags:4e0_MAGE', 'LIVE', 'STALE']);
    }

    /**
     * Build a Predis-shaped test double (and matching pipeline) that records every command.
     *
     * @return PredisClient
     */
    private function createRedisDouble(): PredisClient
    {
        return new RedisTagAdapterTestClient();
    }

    private function setPrivate(string $property, $value): void
    {
        $ref = new \ReflectionProperty(RedisTagAdapter::class, $property);
        $ref->setValue($this->adapter, $value);
    }

    private function assertCommand(string $method, array $args): void
    {
        $this->assertContains(
            [$method, $args],
            $this->redis->commands,
            sprintf('Expected command %s(%s) was not issued', $method, json_encode($args))
        );
    }

    private function assertNoCommand(string $method, ?array $args = null): void
    {
        foreach ($this->redis->commands as $command) {
            if ($command[0] !== $method) {
                continue;
            }
            if ($args === null || $command[1] === $args) {
                $this->fail(sprintf('Did not expect command %s(%s)', $method, implode(', ', $args ?? $command[1])));
            }
        }
        $this->addToAssertionCount(1);
    }
}
