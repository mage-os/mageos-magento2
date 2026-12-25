<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Migration;

/**
 * Turns a row of MySQL into a line of COPY, the text format of Postgres.
 */
class RowEncoder
{
    private const ESCAPES = ['\\' => '\\\\', "\n" => '\\n', "\r" => '\\r', "\t" => '\\t'];

    private const ZERO_DATE = '/^(?:0000-|\d{4}-00|\d{4}-\d\d-00)/';

    /** @var array<int, array{0: string, 1: bool}> */
    private array $columns;

    /**
     * @param array<int, array{0: string, 1: bool}> $columns Postgres type and whether NULL is allowed
     */
    public function __construct(array $columns)
    {
        $this->columns = array_values($columns);
    }

    public function encode(array $row): string
    {
        $line = [];
        foreach (array_values($row) as $i => $value) {
            $line[] = $this->value($value, ...$this->columns[$i]);
        }
        return implode("\t", $line);
    }

    private function value(?string $value, string $type, bool $nullable): string
    {
        if ($value === null) {
            return '\\N';
        }
        if ($type === 'bytea') {
            return '\\\\x' . bin2hex($value);
        }
        if ($type === 'date' || str_starts_with($type, 'timestamp')) {
            // Postgres has no zero date
            return preg_match(self::ZERO_DATE, $value) ? ($nullable ? '\\N' : '1970-01-01 00:00:00') : $value;
        }
        // Postgres does not store the zero byte in a text
        return strtr(str_replace("\0", '', $value), self::ESCAPES);
    }
}
