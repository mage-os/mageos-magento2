<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\GraphQl\Test\Unit\Plugin;

use Magento\Framework\GraphQlSchemaStitching\GraphQlReader;
use Magento\GraphQl\Plugin\OptionalEnumValues;
use PHPUnit\Framework\TestCase;

class OptionalEnumValuesTest extends TestCase
{
    public function testNoProviders(): void
    {
        $plugin = new OptionalEnumValues(['EntityTypes' => 'No entities available.']);
        $schema = ['EntityTypes' => ['items' => []]];
        $result = $plugin->afterRead($this->createStub(GraphQlReader::class), $schema);
        $items = $result['EntityTypes']['items'];
        self::assertSame(['UNAVAILABLE'], array_keys($items));
        self::assertSame('No entities available.', $items['UNAVAILABLE']['description']);
    }

    public function testOnlyConfiguredEmptyEnumsAreChanged(): void
    {
        $plugin = new OptionalEnumValues(['EntityTypes' => 'No entities available.']);
        $schema = ['CustomEnum' => ['items' => []]];
        $reader = $this->createStub(GraphQlReader::class);
        self::assertSame($schema, $plugin->afterRead($reader, $schema));
        $schema['EntityTypes']['items']['CUSTOM'] = ['name' => 'custom', '_value' => 'CUSTOM'];
        self::assertSame($schema, $plugin->afterRead($reader, $schema));
    }
}
