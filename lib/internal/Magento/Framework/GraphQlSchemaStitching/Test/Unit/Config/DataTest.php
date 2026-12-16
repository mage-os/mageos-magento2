<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\GraphQlSchemaStitching\Test\Unit\Config;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Config\CacheInterface;
use Magento\Framework\Config\ReaderInterface;
use Magento\Framework\GraphQlSchemaStitching\Config\CompiledSchema;
use Magento\Framework\GraphQlSchemaStitching\Config\Data;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Serialize\Serializer\Igbinary;
use Magento\Framework\Serialize\Serializer\Json;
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

    public function testCachesTheSchemaInIgbinaryFormatUnderItsOwnId(): void
    {
        $this->igbinary->method('isAvailable')->willReturn(true);
        $this->igbinary->expects($this->once())->method('serialize')->with(self::SCHEMA)->willReturn('binary');
        $reader = $this->createMock(ReaderInterface::class);
        $reader->expects($this->once())->method('read')->willReturn(self::SCHEMA);
        $this->cache->expects($this->once())->method('load')->with('schema_igbinary')->willReturn(false);
        $this->cache->expects($this->once())->method('save')->with('binary', 'schema_igbinary', ['EAV']);

        $data = new Data($reader, $this->cache, 'schema', null, ['EAV'], $this->igbinary, $this->unavailable);

        $this->assertSame('Query', $data->get('Query/name'));
    }

    public function testLoadsTheCachedIgbinarySchema(): void
    {
        $this->igbinary->method('isAvailable')->willReturn(true);
        $this->igbinary->expects($this->once())->method('unserialize')->with('binary')->willReturn(self::SCHEMA);
        $reader = $this->createMock(ReaderInterface::class);
        $reader->expects($this->never())->method('read');
        $this->cache->expects($this->once())->method('load')->with('schema_igbinary')->willReturn('binary');

        $data = new Data($reader, $this->cache, 'schema', null, null, $this->igbinary, $this->unavailable);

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
        $data = new Data($reader, $this->cache, 'schema', $serializer, null, $this->igbinary, $this->unavailable);

        $this->assertSame(self::SCHEMA, $data->get());
    }

    public function testServesTheCompiledSchemaWithoutLoadingTheCachedOne(): void
    {
        $this->igbinary->expects($this->once())->method('isAvailable')->willReturn(true);
        $this->igbinary->expects($this->never())->method('unserialize');
        $this->cache->expects($this->once())->method('load')->with('schema_igbinary_hash')->willReturn('known');
        $compiledSchema = $this->createCompiledSchema('known', self::SCHEMA);
        $compiledSchema->expects($this->never())->method('save');

        $reader = $this->createStub(ReaderInterface::class);
        $data = new Data($reader, $this->cache, 'schema', null, null, $this->igbinary, $compiledSchema);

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
        $data = new Data($reader, $this->cache, 'schema', new Json(), null, $this->igbinary, $compiledSchema);

        $this->assertSame(self::SCHEMA, $data->get());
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
        new Data($reader, $this->cache, 'schema', new Json(), ['EAV'], $this->igbinary, $compiledSchema);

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
        $data = new Data($reader, $this->cache, 'schema', new Json(), null, $this->igbinary, $compiledSchema);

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
}
