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
 * "Flush Cache Storage" has to empty both levels of a two-level cache.
 */
class SymfonyL2CacheClearTest extends TestCase
{
    /**
     * "Flush Cache Storage" in the Admin calls clear() on the backend of each frontend
     *
     * @return void
     */
    public function testSymfonyL2CacheBackendCanBeCleared(): void
    {
        $frontend = Bootstrap::getObjectManager()->create(Factory::class)->create([
            'backend' => 'symfony_l2',
            'id_prefix' => 'l2_clear_',
            'backend_options' => [
                'remote_backend' => 'file',
                'remote_backend_options' => ['cache_dir' => 'l2_clear_remote'],
                'local_backend' => 'file',
                'local_backend_options' => ['cache_dir' => 'l2_clear_local'],
            ],
        ]);
        $this->assertTrue($frontend->save('data', 'identifier', ['tag']));
        $this->assertSame('data', $frontend->load('identifier'));

        $this->assertTrue($frontend->getBackend()->clear());

        $this->assertFalse($frontend->load('identifier'));
        $this->assertFalse($frontend->getBackend()->getLocal()->load('identifier'));
        $this->assertFalse($frontend->getBackend()->getRemote()->load('identifier'));
    }
}
