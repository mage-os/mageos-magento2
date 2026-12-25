<?php
declare(strict_types=1);

namespace Morozov\PgCompat\DB\Connection;

use Morozov\PgCompat\DB\Dialect\PgIdentifier;

/**
 * Postgres lowercases names written without quotes, so an alias declared as "quoteItem" is not found by a
 * condition that says quoteItem.id. Such references get the quotes of the declaration.
 */
class MixedCaseAliases
{
    public const SQLSTATES = ['42P01', '42703'];

    /**
     * Quote references to aliases with capital letters, or return null if there are none
     *
     * @param string $sql
     * @return string|null The query with quoted references, or null when there is nothing to quote
     */
    public function quoteReferences(string $sql): ?string
    {
        preg_match_all('/\bAS\s+"(\w*[A-Z]\w*)"/', $sql, $aliases);
        if (!$aliases[1]) {
            return null;
        }
        $names = implode('|', array_unique($aliases[1]));
        // Quoted text and names are matched first and left as they are.
        $quoted = preg_replace_callback(
            '/\'(?:[^\']|\'\')*\'|"(?:[^"]|"")*"|(?<![\w.:])(' . $names . ')(?=\s*\.)/',
            static fn (array $m) => isset($m[1]) ? PgIdentifier::quote($m[1]) : $m[0],
            $sql
        );
        return $quoted === $sql ? null : $quoted;
    }
}
