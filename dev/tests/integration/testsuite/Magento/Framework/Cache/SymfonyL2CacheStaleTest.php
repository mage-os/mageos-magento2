<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Cache;

use Magento\Framework\App\Cache\Frontend\Factory;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Web nodes share the remote level of a two-level cache and keep local copies.
 */
class SymfonyL2CacheStaleTest extends TestCase
{
    /**
     * A tag purged on one web node must reach the local copies of another node that serves stale entries
     *
     * @return void
     */
    public function testSymfonyL2CacheRebuildsEntryPurgedOnAnotherNode(): void
    {
        $node = fn (string $name): FrontendInterface => Bootstrap::getObjectManager()->create(Factory::class)->create([
            'backend' => 'symfony_l2',
            'id_prefix' => 'l2_stale_',
            'backend_options' => [
                'remote_backend' => 'file',
                'remote_backend_options' => ['cache_dir' => 'l2_stale_remote'],
                'local_backend' => 'file',
                'local_backend_options' => ['cache_dir' => 'l2_stale_' . $name],
                'use_stale_cache' => true,
            ],
        ]);
        $first = $node('first');
        $second = $node('second');
        $first->save('old', 'identifier', ['tag']);
        $this->assertSame('old', $second->load('identifier'));

        $first->clean(CacheConstants::CLEANING_MODE_MATCHING_TAG, ['tag']);

        $this->assertFalse($second->load('identifier'));
        $second->save('new', 'identifier', ['tag']);
        $this->assertSame('new', $first->load('identifier'));
        $this->assertSame('new', $node('second')->load('identifier'));
    }
}
