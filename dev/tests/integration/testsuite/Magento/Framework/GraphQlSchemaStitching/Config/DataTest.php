<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\GraphQlSchemaStitching\Config;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Cache\CacheConstants;
use Magento\Framework\Config\ReaderInterface;
use Magento\Framework\Serialize\Serializer\Igbinary;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Serialize\Serializer\Signed;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Cache;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[
    AppArea('graphql'),
    Cache('config', true),
]
class DataTest extends TestCase
{
    /**
     * Virtual type that GraphQl and CatalogGraphQl configure
     */
    private const SCHEMA_DATA = 'Magento\Framework\GraphQl\Config\Data';

    private const CACHE_ID = 'Magento_Framework_GraphQlSchemaStitching_Config_Data';

    /**
     * @var \Magento\Framework\App\Cache\Type\Config
     */
    private $cache;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->cache = Bootstrap::getObjectManager()->get(\Magento\Framework\App\Cache\Type\Config::class);
        $this->cache->clean();
    }

    #[RequiresPhpExtension('igbinary')]
    public function testCachesTheSchemaInSignedIgbinaryFormat(): void
    {
        $fresh = Bootstrap::getObjectManager()->create(self::SCHEMA_DATA);
        $this->assertInstanceOf(Data::class, $fresh);
        $this->assertArrayHasKey('products', $fresh->get('Query/fields'));

        $this->assertFalse($this->cache->load(self::CACHE_ID));
        $cached = $this->cache->load(self::CACHE_ID . '_igbinary_signed');
        $signed = new Signed(new Igbinary(), Bootstrap::getObjectManager()->get(DeploymentConfig::class));
        $this->assertSame($fresh->get(), $signed->unserialize($cached));
        $this->assertSame($fresh->get(), $this->createWithUnusedReader()->get());
    }

    #[RequiresPhpExtension('igbinary')]
    public function testRebuildsAnUnsignedCacheEntry(): void
    {
        $planted = igbinary_serialize(['Query' => ['planted' => new \stdClass()]]);
        $this->cache->save($planted, self::CACHE_ID . '_igbinary_signed');

        $data = Bootstrap::getObjectManager()->create(self::SCHEMA_DATA);

        $this->assertNull($data->get('Query/planted'));
        $this->assertArrayHasKey('products', $data->get('Query/fields'));
    }

    public function testCachesTheSchemaAsJsonWithoutTheExtension(): void
    {
        $igbinary = $this->createStub(Igbinary::class);
        $igbinary->method('isAvailable')->willReturn(false);
        $fresh = Bootstrap::getObjectManager()->create(self::SCHEMA_DATA, ['igbinary' => $igbinary]);

        $this->assertFalse($this->cache->load(self::CACHE_ID . '_igbinary_signed'));
        $this->assertSame($fresh->get(), (new Json())->unserialize($this->cache->load(self::CACHE_ID)));
    }

    public function testCleaningTheEavCacheTagForgetsTheCompiledSchema(): void
    {
        $compiledSchema = $this->createStub(CompiledSchema::class);
        $compiledSchema->method('isAvailable')->willReturn(true);
        $igbinary = $this->createStub(Igbinary::class);
        $igbinary->method('isAvailable')->willReturn(false);
        Bootstrap::getObjectManager()->create(
            self::SCHEMA_DATA,
            ['igbinary' => $igbinary, 'compiledSchema' => $compiledSchema]
        );
        $this->assertSame(
            hash('sha256', $this->cache->load(self::CACHE_ID)),
            $this->cache->load(self::CACHE_ID . '_hash')
        );

        $this->cache->clean(CacheConstants::CLEANING_MODE_MATCHING_TAG, ['EAV']);

        $this->assertFalse($this->cache->load(self::CACHE_ID));
        $this->assertFalse($this->cache->load(self::CACHE_ID . '_hash'));
    }

    /**
     * Create the schema data with a reader that fails when the cache isn't used
     *
     * @return Data
     */
    private function createWithUnusedReader(): Data
    {
        $reader = $this->createMock(ReaderInterface::class);
        $reader->expects($this->never())->method('read');
        return Bootstrap::getObjectManager()->create(self::SCHEMA_DATA, ['reader' => $reader]);
    }
}
