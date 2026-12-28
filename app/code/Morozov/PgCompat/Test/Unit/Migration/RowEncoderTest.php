<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\Migration;

use Morozov\PgCompat\Migration\RowEncoder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RowEncoderTest extends TestCase
{
    #[DataProvider('values')]
    public function testValueIsWrittenForCopy(?string $value, string $type, bool $nullable, string $expected): void
    {
        self::assertSame($expected, (new RowEncoder(['column' => [$type, $nullable]]))->encode([$value]));
    }

    public static function values(): array
    {
        return [
            'null' => [null, 'text', true, '\N'],
            'empty text is not null' => ['', 'text', true, ''],
            'text that looks like null' => ['\N', 'text', true, '\\\\N'],
            'special characters' => ["a\tb\nc\rd\\e", 'text', true, 'a\tb\nc\rd\\\\e'],
            'zero byte in a text' => ["a\0b", 'character varying', true, 'ab'],
            'binary' => ["\0\xff\\", 'bytea', true, '\\\\x00ff5c'],
            'date' => ['2026-12-23 10:00:00', 'timestamp without time zone', true, '2026-12-23 10:00:00'],
            'zero date' => ['0000-00-00 00:00:00', 'timestamp without time zone', true, '\N'],
            'required zero date' => ['0000-00-00', 'date', false, '1970-01-01 00:00:00'],
            'date without a day' => ['2026-12-00', 'date', true, '\N'],
            'text that looks like a zero date' => ['0000-00-00', 'text', true, '0000-00-00'],
        ];
    }

    public function testColumnsAreSeparatedByTabs(): void
    {
        $encoder = new RowEncoder(['id' => ['integer', false], 'name' => ['text', true], 'note' => ['text', true]]);

        self::assertSame("1\tShirt\t\\N", $encoder->encode(['1', 'Shirt', null]));
    }
}
