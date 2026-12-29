<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Cache;

use Magento\Framework\App\Cache\Frontend\Factory;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapterProvider;
use Magento\Framework\Cache\Frontend\Decorator\TagScope;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

/**
 * Verify the database frontend against its storage, since a filesystem fallback also passes a round trip.
 */
class SymfonyDatabaseAdapterTest extends TestCase
{
    /**
     * A fresh frontend must be able to read a tagged entry written to the configured tables.
     */
    #[DbIsolation(true)]
    public function testTaggedEntryUsesDatabase(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $factory = $objectManager->get(Factory::class);
        $options = ['backend' => 'database', 'id_prefix' => 'dbtest_'];
        $writer = $factory->create($options);
        self::assertTrue($writer->save('value', 'record', ['test_tag'], 3600));
        self::assertSame('value', $writer->load('record'));

        $resource = $objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $select = $connection->select()
            ->from(['c' => $resource->getTableName('cache')], 'id')
            ->join(['t' => $resource->getTableName('cache_tag')], 't.cache_id = c.id', [])
            ->where('c.id = ?', 'dbtest_RECORD')
            ->where('t.tag = ?', 'TEST_TAG');
        self::assertSame('dbtest_RECORD', $connection->fetchOne($select));

        $reader = $factory->create($options);
        self::assertSame('value', $reader->load('record'));
        self::assertTrue($reader->remove('record'));
        self::assertFalse($writer->load('record'));
        self::assertFalse($connection->fetchOne($select));
    }

    /**
     * A scoped tag clean must use the existing index even when an entry has many tags.
     */
    #[DbIsolation(true)]
    public function testCleanIntersectsScopesAndPreservesOtherFrontends(): void
    {
        $factory = Bootstrap::getObjectManager()->get(Factory::class);
        $options = ['backend' => 'database', 'frontend_id' => 'page_cache', 'id_prefix' => 'dbone_'];
        $app = $factory->create($options);
        $page = new TagScope($app, 'FPC');
        $other = new TagScope($factory->create(array_replace($options, ['id_prefix' => 'dbtwo_'])), 'FPC');
        $tags = ['cms.alpha', 'shared', 'store', 'category', 'product'];
        $page->save('first', 'a', $tags);
        $page->save('second', 'b', ['cms.beta']);
        $page->save('control', 'c', ['shared']);
        $app->save('block', 'd', $tags);
        $other->save('other', 'a', $tags);
        self::assertSame('first', $page->load('a'));
        self::assertSame('other', $other->load('a'));

        $cleaner = new TagScope($factory->create($options), 'FPC');
        self::assertTrue($cleaner->clean(CacheConstants::CLEANING_MODE_MATCHING_ANY_TAG, ['cms.alpha', 'cms.beta']));
        self::assertFalse($page->load('a'));
        self::assertFalse($page->load('b'));
        self::assertSame('control', $page->load('c'));
        self::assertSame('block', $app->load('d'));
        self::assertSame('other', $other->load('a'));
    }

    /**
     * Check both the data and the tag rows after replacing and removing a key.
     */
    #[DbIsolation(true)]
    public function testOverwriteReplacesTagRows(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $resource = $objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $select = $connection->select()
            ->from($resource->getTableName('cache_tag'), 'tag')
            ->where('cache_id = ?', 'dbtest_UPDATE');
        $cache = $objectManager->get(Factory::class)->create(['backend' => 'database', 'id_prefix' => 'dbtest_']);
        $cache->save('before', 'update', ['old']);
        self::assertSame('before', $cache->load('update'));
        $cache->save('after', 'update', ['new']);
        self::assertSame('after', $cache->load('update'));
        self::assertEqualsCanonicalizing(['NEW', 'MAGE'], $connection->fetchCol($select));
        self::assertTrue($cache->clean(CacheConstants::CLEANING_MODE_MATCHING_ANY_TAG, ['old']));
        self::assertSame('after', $cache->load('update'));
        self::assertTrue($cache->remove('update'));
        self::assertSame([], $connection->fetchCol($select));
    }

    /**
     * Third-party identities can share the entire 100-character prefix stored by cache_tag.
     */
    #[DbIsolation(true)]
    public function testLongTagsRemainDistinct(): void
    {
        $factory = Bootstrap::getObjectManager()->get(Factory::class);
        $cache = $factory->create(['backend' => 'database', 'id_prefix' => 'dbtest_']);
        $prefix = str_repeat('X', 100);
        $cache->save('first', 'one', [$prefix . '1']);
        $cache->save('second', 'two', [$prefix . '2']);
        self::assertSame('first', $cache->load('one'));
        self::assertTrue($cache->clean(CacheConstants::CLEANING_MODE_MATCHING_ANY_TAG, [$prefix . '1']));
        self::assertFalse($cache->load('one'));
        self::assertSame('second', $cache->load('two'));
    }

    /**
     * The Symfony pool and the Magento tag adapter must agree on keys without storing version rows.
     */
    #[DbIsolation(true)]
    public function testDatabasePoolUsesTheTagIndex(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $provider = $objectManager->get(SymfonyAdapterProvider::class);
        $pool = $provider->createAdapter('database', [], 'dbnative_', 3600);
        $index = $provider->createTagAdapter('database', $pool, 'dbnative_');
        self::assertTrue($pool->save($pool->getItem('one')->set('first')->tag(['A', 'B'])));
        self::assertTrue($pool->save($pool->getItem('two')->set('second')->tag('B')));
        self::assertTrue($pool->save($pool->getItem('three')->set('third')->tag('C')));

        $resource = $objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $select = $connection->select()
            ->from($resource->getTableName('cache'), 'id')
            ->where('id LIKE ?', 'dbnative%');
        self::assertEqualsCanonicalizing(
            ['dbnative_one', 'dbnative_two', 'dbnative_three'],
            $connection->fetchCol($select)
        );
        self::assertSame(['one'], $index->getIdsMatchingTags(['A', 'B', 'B']));
        self::assertEqualsCanonicalizing(['one', 'two'], $index->getIdsMatchingAnyTags(['A', 'B']));
        self::assertSame(['three'], array_values($index->getIdsNotMatchingTags(['A', 'B'])));
        self::assertTrue($pool->invalidateTags(['A', 'C']));
        self::assertFalse($pool->getItem('one')->isHit());
        self::assertSame('second', $pool->getItem('two')->get());
        self::assertFalse($pool->getItem('three')->isHit());
    }

    /**
     * Null is a cacheable value. Its serialized envelope must never reach callers.
     */
    #[DbIsolation(true)]
    public function testCachedNullIsAHit(): void
    {
        $provider = Bootstrap::getObjectManager()->get(SymfonyAdapterProvider::class);
        $pool = $provider->createAdapter('database', [], 'dbnull_', 3600);
        self::assertTrue($pool->save($pool->getItem('entry')->set(null)->tag('EMPTY')));
        $item = $pool->getItem('entry');
        self::assertTrue($item->isHit());
        self::assertNull($item->get());
        self::assertTrue($pool->invalidateTags(['EMPTY']));
        self::assertFalse($pool->hasItem('entry'));
    }

    /**
     * Tags from the previous read are metadata, not dependencies of the next write.
     */
    #[DbIsolation(true)]
    public function testReplacementCanDropAllTags(): void
    {
        $provider = Bootstrap::getObjectManager()->get(SymfonyAdapterProvider::class);
        $pool = $provider->createAdapter('database', [], 'dbreplace_', 3600);
        self::assertTrue($pool->save($pool->getItem('entry')->set('before')->tag('PREVIOUS')));
        self::assertTrue($pool->save($pool->getItem('entry')->set('after')));
        self::assertTrue($pool->invalidateTags(['PREVIOUS']));
        self::assertSame('after', $pool->getItem('entry')->get());
    }

    /**
     * Reads through the same pool see pending values.
     */
    #[DbIsolation(true)]
    public function testDeferredWriteIsVisibleToThePool(): void
    {
        $provider = Bootstrap::getObjectManager()->get(SymfonyAdapterProvider::class);
        $pool = $provider->createAdapter('database', [], 'dbread_', 3600);
        self::assertTrue($pool->saveDeferred($pool->getItem('one')->set('first')));
        self::assertTrue($pool->hasItem('one'));
        self::assertTrue($pool->saveDeferred($pool->getItem('two')->set('second')));
        self::assertSame('second', $pool->getItem('two')->get());
    }

    /**
     * A later save or removal supersedes earlier deferred work on the same key.
     */
    #[DbIsolation(true)]
    public function testCommitCannotRestoreAnOlderValue(): void
    {
        $provider = Bootstrap::getObjectManager()->get(SymfonyAdapterProvider::class);
        $pool = $provider->createAdapter('database', [], 'dborder_', 3600);
        $replacement = $pool->getItem('one')->set('replacement');
        self::assertTrue($pool->saveDeferred($pool->getItem('one')->set('old')));
        self::assertTrue($pool->save($replacement));
        self::assertTrue($pool->saveDeferred($pool->getItem('two')->set('removed')));
        self::assertTrue($pool->deleteItem('two'));
        self::assertTrue($pool->commit());
        self::assertSame('replacement', $pool->getItem('one')->get());
        self::assertFalse($pool->hasItem('two'));
    }

    /**
     * A tag purge issued before commit must include pending entries.
     */
    #[DbIsolation(true)]
    public function testInvalidationIncludesPendingTags(): void
    {
        $provider = Bootstrap::getObjectManager()->get(SymfonyAdapterProvider::class);
        $pool = $provider->createAdapter('database', [], 'dbpending_', 3600);
        self::assertTrue($pool->saveDeferred($pool->getItem('one')->set('old')->tag('MATCH')));
        self::assertTrue($pool->saveDeferred($pool->getItem('two')->set('control')->tag('OTHER')));
        self::assertTrue($pool->invalidateTags(['MATCH']));
        self::assertTrue($pool->commit());
        self::assertFalse($pool->getItem('one')->isHit());
        self::assertSame('control', $pool->getItem('two')->get());
    }

    /**
     * Rows of the Zend based cache survive an upgrade. They never expire and contain the plain string.
     */
    #[DbIsolation(true)]
    public function testRowOfThePreviousCacheIsReplaced(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $resource = $objectManager->get(ResourceConnection::class);
        $resource->getConnection()->insert($resource->getTableName('cache'), [
            'id' => 'dbold_RECORD',
            'data' => '{"system":"plain JSON"}',
            'create_time' => time(),
            'update_time' => time(),
            'expire_time' => 0
        ]);
        $cache = $objectManager->get(Factory::class)->create(['backend' => 'database', 'id_prefix' => 'dbold_']);
        self::assertFalse($cache->load('record'));
        self::assertTrue($cache->save('value', 'record', ['test_tag']));
        self::assertSame('value', $cache->load('record'));
    }

    /**
     * The daily cron job must keep the tables from growing with every page that has expired.
     */
    #[DbIsolation(true)]
    public function testCleanOldRemovesExpiredEntries(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $resource = $objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $cache = $objectManager->get(Factory::class)->create(['backend' => 'database', 'id_prefix' => 'dbprune_']);
        foreach (['expired' => 3600, 'valid' => 3600, 'unlimited' => null] as $id => $lifetime) {
            self::assertTrue($cache->save($id, $id, ['test_tag'], $lifetime));
            self::assertSame($id, $cache->load($id));
        }
        $table = $resource->getTableName('cache');
        $connection->update($table, ['expire_time' => time() - 1], ['id = ?' => 'dbprune_EXPIRED']);
        self::assertTrue($cache->clean(CacheConstants::CLEANING_MODE_OLD));

        $expected = ['dbprune_VALID', 'dbprune_UNLIMITED'];
        $select = $connection->select()->from($table, 'id')->where('id LIKE ?', 'dbprune%');
        self::assertEqualsCanonicalizing($expected, $connection->fetchCol($select));
        $select = $connection->select()->distinct()
            ->from($resource->getTableName('cache_tag'), 'cache_id')
            ->where('cache_id LIKE ?', 'dbprune%');
        self::assertEqualsCanonicalizing($expected, $connection->fetchCol($select));
    }

    /**
     * Symfony's tag wrapper stores the version of each tag with an expiry of 0, which means that it never expires.
     */
    #[DbIsolation(true)]
    public function testPoolStoresTagVersions(): void
    {
        $pool = Bootstrap::getObjectManager()->get(SymfonyAdapterProvider::class)
            ->createAdapter('database', [], 'dbversion_', 600);
        $writer = new TagAwareAdapter($pool);
        self::assertTrue($writer->save($writer->getItem('page')->set('value')->tag('CONTENT')));

        self::assertSame('value', (new TagAwareAdapter($pool))->getItem('page')->get());
        self::assertTrue((new TagAwareAdapter($pool))->invalidateTags(['CONTENT']));
        self::assertFalse((new TagAwareAdapter($pool))->getItem('page')->isHit());
    }

    /**
     * An explicit PSR-6 expiry of zero is different from the backend's unlimited lifetime.
     */
    #[DbIsolation(true)]
    public function testImmediateExpiryRemovesDataAndTags(): void
    {
        $provider = Bootstrap::getObjectManager()->get(SymfonyAdapterProvider::class);
        $pool = $provider->createAdapter('database', [], 'dbexpire_', 3600);
        $index = $provider->createTagAdapter('database', $pool, 'dbexpire_');
        $item = $pool->getItem('expire')->set('value')->tag('SHORT');
        self::assertTrue($pool->save($item));
        self::assertSame(['expire'], $index->getIdsMatchingTags(['SHORT']));
        self::assertTrue($pool->save($item->expiresAfter(0)));
        self::assertFalse($pool->hasItem('expire'));
        self::assertSame([], $index->getIdsMatchingTags(['SHORT']));
    }
}
