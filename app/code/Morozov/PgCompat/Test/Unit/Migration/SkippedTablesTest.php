<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\Migration;

use Morozov\PgCompat\Migration\SkippedTables;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SkippedTablesTest extends TestCase
{
    #[DataProvider('rebuilt')]
    public function testTablesThatMagentoFillsAreLeftOut(string $table): void
    {
        self::assertNotNull((new SkippedTables())->reason($table));
    }

    public static function rebuilt(): array
    {
        return array_map(static fn (string $table) => [$table], [
            'catalog_product_index_price', 'catalog_category_product_index_store1', 'catalog_product_flat_1',
            'cataloginventory_stock_status', 'catalogrule_product_price', 'inventory_stock_2', 'customer_grid_flat',
            'catalog_product_price_cl', 'mview_state', 'cron_schedule', 'session',
        ]);
    }

    #[DataProvider('data')]
    public function testDataIsCopied(string $table): void
    {
        self::assertNull((new SkippedTables())->reason($table));
    }

    public static function data(): array
    {
        return array_map(static fn (string $table) => [$table], [
            'sales_order', 'sales_order_grid', 'catalog_product_entity', 'cataloginventory_stock_item',
            'inventory_stock', 'inventory_source_item', 'inventory_reservation', 'catalogrule', 'quote', 'customer_entity', 'url_rewrite',
            'core_config_data', 'sequence_order_1', 'oauth_token', 'setup_module', 'patch_list',
        ]);
    }

    public function testUserCanLeaveOutMore(): void
    {
        $tables = new SkippedTables();

        self::assertSame('left out with --skip', $tables->reason('report_event', ['report_*']));
        self::assertNull($tables->reason('sales_order', ['report_*']));
    }
}
