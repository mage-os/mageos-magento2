<?php
declare(strict_types=1);

namespace Morozov\PgCompat\DB\Dialect;

/**
 * The number MySQL reads from a text: '12abc' is 12, '' and 'abc' are 0.
 */
class TextAsNumber
{
    public static function read(string $text): string
    {
        return preg_match('/^\s*([-+]?(?:\d+(?:\.\d*)?|\.\d+)(?:e[-+]?\d+)?)/i', $text, $m) ? $m[1] : '0';
    }
}
