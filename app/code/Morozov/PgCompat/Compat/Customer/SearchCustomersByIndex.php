<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Compat\Customer;

use Magento\Customer\Model\ResourceModel\Grid\Collection;
use Magento\Framework\Locale\ResolverInterface;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;
use Morozov\PgCompat\DB\Dialect\TextSearchIndex;

/**
 * Lets the search field of the customer grid use the index of the grid.
 *
 * Core also looks at the region name, which comes from a joined table. One such condition among the others makes
 * Postgres read every customer, so the regions are looked up first.
 */
class SearchCustomersByIndex
{
    /**
     * @param ResolverInterface $localeResolver
     */
    public function __construct(private readonly ResolverInterface $localeResolver)
    {
    }

    /**
     * Search the customer grid with the text search index
     *
     * @param Collection $subject
     * @param callable $proceed
     * @param string $value
     * @return Collection
     */
    public function aroundAddFullTextFilter(Collection $subject, callable $proceed, string $value): Collection
    {
        $connection = $subject->getConnection();
        $columns = $connection instanceof Postgres ? $this->searchedColumns($subject, $connection) : [];
        if (!$columns) {
            return $proceed($value);
        }
        foreach (preg_split('/\s+/', $value, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $conditions = TextSearchIndex::wordConditions($columns, $word, $connection->quote(...));
            $regions = $this->findRegions($subject, $connection, $word);
            if ($regions) {
                $conditions[] = $connection->quoteInto('main_table.billing_region_id IN (?)', $regions);
            }
            $subject->getSelect()->where(implode(' OR ', $conditions));
        }
        return $subject;
    }

    /**
     * Get the columns of the text search index
     *
     * @param Collection $collection
     * @param Postgres $connection
     * @return string[]
     */
    private function searchedColumns(Collection $collection, Postgres $connection): array
    {
        foreach ($connection->getIndexList($collection->getMainTable()) as $index) {
            if (strtolower($index['INDEX_TYPE']) === 'fulltext') {
                return array_map(static fn (string $column) => 'main_table.' . $column, $index['COLUMNS_LIST']);
            }
        }
        return [];
    }

    /**
     * Find the regions whose name has the word
     *
     * @param Collection $collection
     * @param Postgres $connection
     * @param string $word
     * @return array
     */
    private function findRegions(Collection $collection, Postgres $connection, string $word): array
    {
        $names = $connection->quoteInto(
            'rnt.region_id = rct.region_id AND rnt.locale = ?',
            $this->localeResolver->getLocale()
        );
        return $connection->fetchCol(
            $connection->select()
                ->from(['rct' => $collection->getTable('directory_country_region')], ['region_id'])
                ->joinLeft(['rnt' => $collection->getTable('directory_country_region_name')], $names, [])
                ->where(implode('', TextSearchIndex::wordConditions(
                    ['COALESCE(rnt.name, rct.default_name)'],
                    $word,
                    $connection->quote(...)
                )))
        );
    }
}
