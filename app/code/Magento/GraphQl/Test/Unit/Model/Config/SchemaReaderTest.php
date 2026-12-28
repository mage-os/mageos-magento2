<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\GraphQl\Test\Unit\Model\Config;

use Magento\Framework\Config\ReaderInterface;
use Magento\Framework\GraphQlSchemaStitching\Common\Reader;
use Magento\GraphQl\Model\Config\SchemaReader;
use PHPUnit\Framework\TestCase;

class SchemaReaderTest extends TestCase
{
    public function testOnlyConfiguredEmptyEnumsReceiveFallbacks(): void
    {
        $reader = $this->createMock(ReaderInterface::class);
        $reader->expects(self::once())->method('read')->with('graphql')->willReturn([
            'EntityTypes' => ['items' => []],
            'CustomEnum' => ['items' => []],
        ]);
        $schemaReader = new SchemaReader($reader, [
            'EntityTypes' => 'No entities available.',
            'AbsentEnum' => 'No values available.',
        ]);

        $result = $schemaReader->read('graphql');
        self::assertSame(['UNAVAILABLE'], array_keys($result['EntityTypes']['items']));
        self::assertSame('No entities available.', $result['EntityTypes']['items']['UNAVAILABLE']['description']);
        self::assertSame([], $result['CustomEnum']['items']);
        self::assertArrayNotHasKey('AbsentEnum', $result);
    }

    public function testLaterReaderCanSupplyAnEnumValue(): void
    {
        $declaration = $this->createStub(ReaderInterface::class);
        $declaration->method('read')->willReturn(['EntityTypes' => ['items' => []]]);
        $schema = ['EntityTypes' => ['items' => ['CUSTOM' => ['name' => 'custom', '_value' => 'CUSTOM']]]];
        $provider = $this->createStub(ReaderInterface::class);
        $provider->method('read')->willReturn($schema);
        $reader = new SchemaReader(new Reader([$declaration, $provider]), ['EntityTypes' => 'No entities available.']);

        self::assertSame($schema, $reader->read());
    }
}
