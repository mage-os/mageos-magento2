<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Cache;

use Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapterProvider;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

/**
 * The slow level of a two-level cache is the store that all web nodes share.
 */
#[DbIsolation(false)]
class TwoLevelSlowBackendTest extends TestCase
{
    /**
     * Another node only sees the database. Its purge must reach the entry in the fast cache of this node.
     *
     * @return void
     */
    public function testDatabaseSharesEntriesAndPurges(): void
    {
        $provider = Bootstrap::getObjectManager()->create(SymfonyAdapterProvider::class);
        $namespace = uniqid('slow_');
        $directory = BP . '/var/cache/' . $namespace;
        $options = ['fast_backend_options' => ['cache_dir' => $directory], 'slow_backend' => 'database'];
        $local = $provider->createAdapter('twolevel', $options, $namespace, 600);
        $create = new \ReflectionMethod($provider, 'createDatabaseAdapter');
        $remote = new TagAwareAdapter($create->invoke($provider, [], $namespace . '_slow', 600));

        try {
            self::assertTrue($local->save($local->getItem('page')->set('before')->tag('CONTENT')));
            self::assertTrue($local->save($local->getItem('other')->set('control')->tag('OTHER')));
            self::assertSame('before', $remote->getItem('page')->get());

            self::assertTrue($remote->invalidateTags(['CONTENT']));

            $reader = $provider->createAdapter('twolevel', $options, $namespace, 600);
            self::assertFalse($reader->getItem('page')->isHit());
            self::assertSame('control', $reader->getItem('other')->get());
        } finally {
            $local->clear();
        }
    }
}
