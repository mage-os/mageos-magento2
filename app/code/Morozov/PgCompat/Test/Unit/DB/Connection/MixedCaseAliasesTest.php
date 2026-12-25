<?php
declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Connection;

use Morozov\PgCompat\DB\Connection\MixedCaseAliases;
use PHPUnit\Framework\TestCase;

class MixedCaseAliasesTest extends TestCase
{
    public function testQuotesReferencesToMixedCaseAliases(): void
    {
        $this->assertSame(
            'SELECT "quoteItem"."a" FROM "t" LEFT JOIN "u" AS "quoteItem" ON t.id = "quoteItem".id'
                . " WHERE t.name = 'quoteItem.id'",
            (new MixedCaseAliases())->quoteReferences(
                'SELECT "quoteItem"."a" FROM "t" LEFT JOIN "u" AS "quoteItem" ON t.id = quoteItem.id'
                    . " WHERE t.name = 'quoteItem.id'"
            )
        );
    }

    public function testHasNothingToDoForLowerCaseAliases(): void
    {
        $this->assertNull((new MixedCaseAliases())->quoteReferences('SELECT a.id FROM "t" AS "a"'));
    }
}
