<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line

namespace Morozov\PgCompat\Migration;

/**
 * Tables whose rows Magento builds itself or does not need after the move.
 */
class SkippedTables
{
    private const REASONS = [
        'filled by the reindex' => '/^(?:catalog_category_product_index.*|catalog_product_index_.*|catalog_product_flat_\d+'
            . '|catalog_category_flat_store_\d+|catalog_product_bundle_(?:price|stock)_index|cataloginventory_stock_status.*'
            . '|catalogrule_(?:product|product_price|group_website)|catalogsearch_fulltext_scope\d+|customer_grid_flat'
            . '|design_config_grid_flat|inventory_stock_\d+|.*_(?:replica|tmp|idx))$/',
        'list of changes for the indexers' => '/^.*_cl$/',
        'state of the indexers' => '/^(?:indexer_state|mview_state)$/',
        'cache, session or schedule' => '/^(?:cache|cache_tag|session|cron_schedule|queue_lock)$/',
    ];

    /** Rows of the new installation that are still needed */
    public const KEPT = ['indexer_state', 'mview_state'];

    /**
     * Get the reason why a table is not copied, or null
     *
     * @param string $table
     * @param string[] $extra Names given by the user; "*" stands for any text
     * @return string|null
     */
    public function reason(string $table, array $extra = []): ?string
    {
        foreach ($extra as $pattern) {
            if (fnmatch($pattern, $table)) {
                return 'left out with --skip';
            }
        }
        foreach (self::REASONS as $reason => $pattern) {
            if (preg_match($pattern, $table)) {
                return $reason;
            }
        }
        return null;
    }
}
