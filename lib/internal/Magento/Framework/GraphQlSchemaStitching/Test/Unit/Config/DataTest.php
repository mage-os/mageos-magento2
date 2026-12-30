<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\GraphQlSchemaStitching\Test\Unit\Config;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Config\CacheInterface;
use Magento\Framework\Config\ReaderInterface;
use Magento\Framework\GraphQlSchemaStitching\Config\CompiledSchema;
use Magento\Framework\GraphQlSchemaStitching\Config\Data;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Serialize\Serializer\Igbinary;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Serialize\Serializer\Signed;
use Magento\Framework\Serialize\SerializerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class DataTest extends TestCase
{
    private const SCHEMA = ['Query' => ['name' => 'Query']];

    /**
     * @var CacheInterface|MockObject
     */
    private $cache;

    /**
     * @var Igbinary|MockObject
     */
    private $igbinary;

    /**
     * @var DeploymentConfig
     */
    private $deploymentConfig;

    /**
     * @var CompiledSchema|Stub
     */
    private $unavailable;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->cache = $this->createMock(CacheInterface::class);
        $this->igbinary = $this->createMock(Igbinary::class);
        $this->deploymentConfig = $this->createStub(DeploymentConfig::class);
        $this->deploymentConfig->method('get')->willReturn('0123456789abcdef0123456789abcdef');
        $this->unavailable = $this->createStub(CompiledSchema::class);
        $this->unavailable->method('isAvailable')->willReturn(false);
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        (new \ReflectionProperty(ObjectManager::class, '_instance'))->setValue(null, null);
    }

    public function testCachesTheSchemaInSignedIgbinaryFormatUnderItsOwnId(): void
    {
        $this->igbinary->method('isAvailable')->willReturn(true);
        $this->igbinary->expects($this->once())->method('serialize')->with(self::SCHEMA)->willReturn('binary');
        $reader = $this->createMock(ReaderInterface::class);
        $reader->expects($this->once())->method('read')->willReturn(self::SCHEMA);
        $this->cache->expects($this->once())->method('load')->with('schema_igbinary_signed')->willReturn(false);
        $this->cache->expects($this->once())->method('save')
            ->with($this->sign('binary'), 'schema_igbinary_signed', ['EAV']);

        $data = $this->createData($reader, ['EAV']);

        $this->assertSame('Query', $data->get('Query/name'));
    }

    public function testLoadsTheCachedSignedIgbinarySchema(): void
    {
        $this->igbinary->method('isAvailable')->willReturn(true);
        $this->igbinary->expects($this->once())->method('unserialize')->with('binary')->willReturn(self::SCHEMA);
        $reader = $this->createMock(ReaderInterface::class);
        $reader->expects($this->never())->method('read');
        $this->cache->expects($this->once())->method('load')->with('schema_igbinary_signed')
            ->willReturn($this->sign('binary'));

        $data = $this->createData($reader);

        $this->assertSame(self::SCHEMA, $data->get());
    }

    public function testRebuildsATamperedCacheEntryWithoutUnserializingIt(): void
    {
        $this->igbinary->method('isAvailable')->willReturn(true);
        $this->igbinary->expects($this->never())->method('unserialize');
        $this->igbinary->method('serialize')->willReturn('binary');
        $reader = $this->createMock(ReaderInterface::class);
        $reader->expects($this->once())->method('read')->willReturn(self::SCHEMA);
        $forged = str_repeat("\0", 32) . 'O:8:"stdClass":0:{}';
        $this->cache->expects($this->exactly(2))->method('load')->with('schema_igbinary_signed')
            ->willReturnOnConsecutiveCalls($forged, false);
        $this->cache->expects($this->once())->method('remove')->with('schema_igbinary_signed');
        $this->cache->expects($this->once())->method('save')->with($this->sign('binary'), 'schema_igbinary_signed');

        $data = $this->createData($reader);

        $this->assertSame(self::SCHEMA, $data->get());
    }

    public function testKeepsTheDefaultFormatWithoutTheExtension(): void
    {
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnMap([
            [Igbinary::class, $this->igbinary],
            [SerializerInterface::class, new Json()],
            [CompiledSchema::class, $this->unavailable],
        ]);
        ObjectManager::setInstance($objectManager);
        $this->igbinary->expects($this->once())->method('isAvailable')->willReturn(false);
        $this->igbinary->expects($this->never())->method('unserialize');
        $this->cache->expects($this->once())->method('load')->with('schema')->willReturn('{"Query":{"name":"Query"}}');

        $data = new Data($this->createStub(ReaderInterface::class), $this->cache, 'schema');

        $this->assertSame(self::SCHEMA, $data->get());
    }

    public function testKeepsAConfiguredSerializer(): void
    {
        $this->igbinary->method('isAvailable')->willReturn(true);
        $this->igbinary->expects($this->never())->method('unserialize');
        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects($this->once())->method('unserialize')->with('custom')->willReturn(self::SCHEMA);
        $this->cache->expects($this->once())->method('load')->with('schema')->willReturn('custom');

        $reader = $this->createStub(ReaderInterface::class);
        $data = $this->createDataWith($this->unavailable, $reader, $serializer);

        $this->assertSame(self::SCHEMA, $data->get());
    }

    public function testServesTheCompiledSchemaWithoutLoadingTheCachedOne(): void
    {
        $this->igbinary->expects($this->once())->method('isAvailable')->willReturn(true);
        $this->igbinary->expects($this->never())->method('unserialize');
        $this->cache->expects($this->once())->method('load')->with('schema_igbinary_signed_hash')->willReturn('known');
        $compiledSchema = $this->createCompiledSchema('known', self::SCHEMA);
        $compiledSchema->expects($this->never())->method('save');

        $reader = $this->createStub(ReaderInterface::class);
        $data = $this->createDataWith($compiledSchema, $reader);

        $this->assertSame(self::SCHEMA, $data->get());
    }

    public function testCompilesTheCachedSchemaWhenThisServerDoesNotHaveIt(): void
    {
        $hash = hash('sha256', '{"Query":{"name":"Query"}}');
        $this->igbinary->expects($this->never())->method('isAvailable');
        $this->cache->expects($this->exactly(2))->method('load')
            ->willReturnMap([['schema_hash', $hash], ['schema', '{"Query":{"name":"Query"}}']]);
        $this->cache->expects($this->never())->method('save');
        $compiledSchema = $this->createCompiledSchema($hash, null);
        $compiledSchema->expects($this->once())->method('save')->with($hash, self::SCHEMA);

        $reader = $this->createMock(ReaderInterface::class);
        $reader->expects($this->never())->method('read');
        $data = $this->createDataWith($compiledSchema, $reader, new Json());

        $this->assertSame(self::SCHEMA, $data->get());
    }

    public function testNeverCompilesATamperedCacheEntry(): void
    {
        $this->igbinary->method('isAvailable')->willReturn(true);
        $this->igbinary->expects($this->never())->method('unserialize');
        $this->igbinary->method('serialize')->willReturn('binary');
        $reader = $this->createMock(ReaderInterface::class);
        $reader->expects($this->once())->method('read')->willReturn(self::SCHEMA);
        $entries = ['schema_igbinary_signed' => str_repeat("\0", 32) . 'O:8:"stdClass":0:{}'];
        $this->cache->method('load')->willReturnCallback(
            function (string $cacheId) use (&$entries) {
                return $entries[$cacheId] ?? false;
            }
        );
        $this->cache->expects($this->once())->method('remove')->willReturnCallback(
            function (string $cacheId) use (&$entries) {
                unset($entries[$cacheId]);
                return true;
            }
        );
        $this->cache->method('save')->willReturnCallback(
            function (string $data, string $cacheId) use (&$entries) {
                $entries[$cacheId] = $data;
                return true;
            }
        );
        $hash = hash('sha256', $this->sign('binary'));
        $compiledSchema = $this->createMock(CompiledSchema::class);
        $compiledSchema->method('isAvailable')->willReturn(true);
        $compiledSchema->expects($this->once())->method('save')->with($hash, self::SCHEMA);

        $data = $this->createDataWith($compiledSchema, $reader);

        $this->assertSame(self::SCHEMA, $data->get());
        $this->assertSame(
            ['schema_igbinary_signed' => $this->sign('binary'), 'schema_igbinary_signed_hash' => $hash],
            $entries
        );
    }

    public function testCachesTheHashWithTheTagsOfTheSchema(): void
    {
        $hash = hash('sha256', '{"Query":{"name":"Query"}}');
        $this->igbinary->expects($this->never())->method('isAvailable');
        $this->cache->method('load')->willReturn(false);
        $saved = [];
        $this->cache->expects($this->exactly(2))->method('save')->willReturnCallback(
            function (string $data, string $cacheId, array $tags) use (&$saved) {
                $saved[] = [$data, $cacheId, $tags];
                return true;
            }
        );
        $compiledSchema = $this->createMock(CompiledSchema::class);
        $compiledSchema->method('isAvailable')->willReturn(true);
        $compiledSchema->expects($this->never())->method('load');
        $compiledSchema->expects($this->once())->method('save')->with($hash, self::SCHEMA);

        $reader = $this->createStub(ReaderInterface::class);
        $reader->method('read')->willReturn(self::SCHEMA);
        $this->createDataWith($compiledSchema, $reader, new Json(), ['EAV']);

        $this->assertSame(
            [['{"Query":{"name":"Query"}}', 'schema', ['EAV']], [$hash, 'schema_hash', ['EAV']]],
            $saved
        );
    }

    public function testResetForgetsTheCompiledSchema(): void
    {
        $this->igbinary->expects($this->never())->method('isAvailable');
        $this->cache->method('load')->willReturn('known');
        $removed = [];
        $this->cache->expects($this->exactly(2))->method('remove')->willReturnCallback(
            function (string $cacheId) use (&$removed) {
                $removed[] = $cacheId;
                return true;
            }
        );
        $compiledSchema = $this->createCompiledSchema('known', self::SCHEMA);
        $reader = $this->createStub(ReaderInterface::class);
        $reader->method('read')->willReturn(['Mutation' => []]);
        $data = $this->createDataWith($compiledSchema, $reader, new Json());

        $data->reset();

        $this->assertSame(['schema_hash', 'schema'], $removed);
        $this->assertSame(['Mutation' => []], $data->get());
    }

    /**
     * @param string $hash
     * @param array|null $schema
     * @return CompiledSchema|MockObject
     */
    private function createCompiledSchema(string $hash, ?array $schema)
    {
        $compiledSchema = $this->createMock(CompiledSchema::class);
        $compiledSchema->method('isAvailable')->willReturn(true);
        $compiledSchema->expects($this->once())->method('load')->with($hash)->willReturn($schema);
        return $compiledSchema;
    }

    /**
     * Create the schema data with igbinary and the test crypt key
     *
     * @param ReaderInterface $reader
     * @param array|null $cacheTags
     * @return Data
     */
    private function createData(ReaderInterface $reader, ?array $cacheTags = null): Data
    {
        return $this->createDataWith($this->unavailable, $reader, null, $cacheTags);
    }

    /**
     * Create the schema data with the given compiled schema
     *
     * @param CompiledSchema $compiledSchema
     * @param ReaderInterface $reader
     * @param SerializerInterface|null $serializer
     * @param array|null $cacheTags
     * @return Data
     */
    private function createDataWith(
        CompiledSchema $compiledSchema,
        ReaderInterface $reader,
        ?SerializerInterface $serializer = null,
        ?array $cacheTags = null
    ): Data {
        return new Data(
            $reader,
            $this->cache,
            'schema',
            $serializer,
            $cacheTags,
            $this->igbinary,
            $this->deploymentConfig,
            $compiledSchema
        );
    }

    /**
     * Sign a payload the way the schema data does with the test crypt key
     *
     * @param string $payload
     * @return string
     */
    private function sign(string $payload): string
    {
        $inner = $this->createStub(SerializerInterface::class);
        $inner->method('serialize')->willReturn($payload);
        return (new Signed($inner, $this->deploymentConfig))->serialize(null);
    }
}
