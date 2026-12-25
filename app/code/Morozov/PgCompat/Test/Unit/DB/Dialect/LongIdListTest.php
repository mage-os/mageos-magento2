<?php
declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\DB\Dialect;

use Morozov\PgCompat\DB\Dialect\LongIdList;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LongIdListTest extends TestCase
{
    public function testListWithoutGapsBecomesItsBounds(): void
    {
        $this->assertSame(
            '("ccp"."product_id" >= 5 AND "ccp"."product_id" <= 1504)',
            (new LongIdList())->condition('"ccp"."product_id" IN(?)', range(1504, 5))
        );
    }

    public function testListWithGapsIsAlsoChecked(): void
    {
        $ids = range(1, 1999, 2);
        $this->assertSame(
            '(entity_id >= 1 AND entity_id <= 1999 AND entity_id + 0::bigint = ANY(\'{' . implode(',', $ids) . '}\'::bigint[]))',
            (new LongIdList())->condition('entity_id in (?)', array_map('strval', $ids))
        );
    }

    public function testVeryLongListIsCheckedAlsoWhenIdsAreFarFromEachOther(): void
    {
        $ids = range(1, 1000000, 100);
        $this->assertSame(
            '(entity_id >= 1 AND entity_id <= 999901 AND entity_id + 0::bigint = ANY(\'{' . implode(',', $ids) . '}\'::bigint[]))',
            (new LongIdList())->condition('entity_id IN (?)', $ids)
        );
    }

    #[DataProvider('unchanged')]
    public function testOtherListsStay(string $text, array $ids): void
    {
        $this->assertNull((new LongIdList())->condition($text, $ids));
    }

    public static function unchanged(): array
    {
        return [
            'short' => ['entity_id IN (?)', range(1, 999)],
            'ids far from each other' => ['entity_id IN (?)', range(1, 100000, 100)],
            'the same id many times' => ['entity_id IN (?)', array_merge(array_fill(0, 1000, 1), [100000])],
            'everything except the list' => ['entity_id NOT IN (?)', range(1, 1000)],
            'expression' => ['COALESCE(a.value, b.value) IN (?)', range(1, 1000)],
            'several conditions' => ['a = 1 OR entity_id IN (?)', range(1, 1000)],
        ];
    }
}
