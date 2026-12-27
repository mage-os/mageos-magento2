<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Serialize\Test\Unit\Serializer;

use Magento\Framework\Serialize\Serializer\Igbinary;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

class IgbinaryTest extends TestCase
{
    /**
     * @var Igbinary
     */
    private Igbinary $igbinary;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->igbinary = new Igbinary();
    }

    public function testIsAvailableReflectsTheLoadedExtension(): void
    {
        $this->assertSame(extension_loaded('igbinary'), $this->igbinary->isAvailable());
    }

    /**
     * @param mixed $value
     */
    #[RequiresPhpExtension('igbinary')]
    #[DataProvider('valueDataProvider')]
    public function testRestoresSerializedValue(mixed $value): void
    {
        $this->assertSame($value, $this->igbinary->unserialize($this->igbinary->serialize($value)));
    }

    /**
     * @return array
     */
    public static function valueDataProvider(): array
    {
        return [
            'string' => ['string'],
            'empty string' => [''],
            'integer' => [10],
            'float' => [10.5],
            'null' => [null],
            'false' => [false],
            'empty array' => [[]],
            'nested array' => [['Query' => ['fields' => ['required' => false, 'type' => null]], 7 => 'ü']],
        ];
    }

    public function testSerializeRejectsResource(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unable to serialize value.');
        $this->igbinary->serialize(STDIN);
    }

    /**
     * @param mixed $value
     */
    #[DataProvider('emptyValueDataProvider')]
    public function testUnserializeRejectsEmptyValue(mixed $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unable to unserialize value.');
        $this->igbinary->unserialize($value);
    }

    /**
     * @return array
     */
    public static function emptyValueDataProvider(): array
    {
        return ['empty string' => [''], 'false' => [false], 'null' => [null]];
    }

    /**
     * @param callable $corrupt
     */
    #[RequiresPhpExtension('igbinary')]
    #[DataProvider('corruptDataProvider')]
    public function testUnserializeRejectsCorruptedValueAndRestoresErrorHandler(callable $corrupt): void
    {
        $value = $corrupt($this->igbinary->serialize(['Query' => ['name' => 'Query']]));
        $handler = static fn () => true;
        set_error_handler($handler);
        try {
            $this->igbinary->unserialize($value);
            $this->fail('A corrupted value must not be accepted.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame('Unable to unserialize value, string is corrupted.', $exception->getMessage());
            $this->assertSame($handler, set_error_handler(null));
            restore_error_handler();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * @return array
     */
    public static function corruptDataProvider(): array
    {
        return [
            'JSON' => [static fn () => '{"Query":{"name":"Query"}}'],
            'truncated' => [static fn (string $value) => substr($value, 0, -4)],
        ];
    }
}
