<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Migration;

/**
 * What is compared in both databases after the copy: a sum of numbers, a length of texts or a count of values.
 */
class Totals
{
    public const SUM = 'sum';
    public const TEXT = 'text';
    public const BYTES = 'bytes';
    public const DATE = 'date';
    public const COUNT = 'count';

    public static function kind(string $type): string
    {
        return match (true) {
            in_array($type, ['smallint', 'integer', 'bigint'], true), str_starts_with($type, 'numeric') => self::SUM,
            in_array($type, ['text', 'citext'], true), str_starts_with($type, 'character') => self::TEXT,
            $type === 'bytea' => self::BYTES,
            $type === 'date', str_starts_with($type, 'timestamp') => self::DATE,
            default => self::COUNT,
        };
    }

    /**
     * @param array<int, ?string> $source
     * @param array<int, ?string> $target
     * @param string[] $columns
     * @return string[] Descriptions of the differences
     */
    public static function differences(array $source, array $target, array $columns): array
    {
        $differences = [];
        foreach (['number of rows', ...$columns] as $i => $name) {
            if (self::normalize($source[$i]) !== self::normalize($target[$i])) {
                $differences[] = sprintf('%s: %s in MySQL, %s in Postgres', $name, $source[$i] ?? 'NULL', $target[$i] ?? 'NULL');
            }
        }
        return $differences;
    }

    private static function normalize(?string $number): ?string
    {
        return $number !== null && str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }
}
