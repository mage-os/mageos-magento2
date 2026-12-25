<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\DB\Dialect;

use Morozov\PgCompat\DB\Dialect\NameResolver;
use PHPUnit\Framework\TestCase;

class NameResolverTest extends TestCase
{
    /**
     * @var NameResolver
     */
    private NameResolver $names;

    protected function setUp(): void
    {
        $this->names = new NameResolver();
    }

    public function testShortNamePassesThroughUnchanged(): void
    {
        $this->assertSame('short_name', $this->names->fit('short_name'));
    }

    public function testLongNameIsTruncatedAndHashed(): void
    {
        $long = str_repeat('a', 100);
        $fitted = $this->names->fit($long);

        $this->assertLessThanOrEqual(63, strlen($fitted));
        $this->assertStringStartsWith(str_repeat('a', 55), $fitted);
        $this->assertMatchesRegularExpression('/_[0-9a-f]{7}$/', $fitted);
    }

    public function testFitIsDeterministic(): void
    {
        $long = str_repeat('b', 80);
        $this->assertSame($this->names->fit($long), $this->names->fit($long));
    }

    public function testFitProducesDifferentHashesForDifferentInputs(): void
    {
        $a = str_repeat('c', 80) . '1';
        $b = str_repeat('c', 80) . '2';
        $this->assertNotSame($this->names->fit($a), $this->names->fit($b));
    }

    public function testConstraintNamePrefixesWithTable(): void
    {
        $this->assertSame(
            'catalog_product_entity_UNQ_SKU',
            $this->names->constraintName('catalog_product_entity', 'UNQ_SKU')
        );
    }

    public function testConstraintNameIsFittedWhenTooLong(): void
    {
        $result = $this->names->constraintName(str_repeat('t', 40), str_repeat('c', 40));
        $this->assertLessThanOrEqual(63, strlen($result));
    }

    public function testRelationNamePrefixesWithTableWhenGiven(): void
    {
        $this->assertSame('my_table_IDX_NAME', $this->names->relationName('IDX_NAME', 'my_table'));
    }

    public function testRelationNameWithoutTableIsUnprefixed(): void
    {
        $this->assertSame('IDX_NAME', $this->names->relationName('IDX_NAME', null));
    }

    public function testIndexNameIsTheOneMagentoGave(): void
    {
        $this->assertSame('QUOTE_STORE_ID', $this->names->indexName('quote_QUOTE_STORE_ID', 'quote', ['store_id'], 'index'));
        $columns = ['query_text', 'store_id', 'num_results'];
        $name = 'SEARCH_QUERY_QUERY_TEXT_STORE_ID_NUM_RESULTS';
        $stored = $this->names->relationName($name, 'search_query');
        $this->assertSame($name, $this->names->indexName($stored, 'search_query', $columns, 'index'));
        $this->assertSame('quote_custom', $this->names->indexName('quote_custom', 'quote', ['store_id'], 'index'));
        $this->assertSame('T_SKU', $this->names->indexName('t_sku_key', 't', ['sku'], 'unique'));
    }
}
