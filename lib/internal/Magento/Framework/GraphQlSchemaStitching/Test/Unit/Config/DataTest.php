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
use Magento\Framework\GraphQlSchemaStitching\Config\Data;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Serialize\Serializer\Igbinary;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Serialize\SerializerInterface;
use PHPUnit\Framework\MockObject\MockObject;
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
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->cache = $this->createMock(CacheInterface::class);
        $this->igbinary = $this->createMock(Igbinary::class);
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

        $data = new Data($reader, $this->cache, 'schema', null, ['EAV'], $this->igbinary);

        $this->assertSame('Query', $data->get('Query/name'));
    }

    public function testLoadsTheCachedIgbinarySchema(): void
    {
        $this->igbinary->method('isAvailable')->willReturn(true);
        $this->igbinary->expects($this->once())->method('unserialize')->with('binary')->willReturn(self::SCHEMA);
        $reader = $this->createMock(ReaderInterface::class);
        $reader->expects($this->never())->method('read');
        $this->cache->expects($this->once())->method('load')->with('schema_igbinary')->willReturn('binary');

        $data = new Data($reader, $this->cache, 'schema', null, null, $this->igbinary);

        $this->assertSame(self::SCHEMA, $data->get());
    }

    public function testKeepsTheDefaultFormatWithoutTheExtension(): void
    {
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnMap([
            [Igbinary::class, $this->igbinary],
            [SerializerInterface::class, new Json()],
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
        $data = new Data($reader, $this->cache, 'schema', $serializer, null, $this->igbinary);

        $this->assertSame(self::SCHEMA, $data->get());
    }
}
