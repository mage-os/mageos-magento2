<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Compat\Catalog;

use Magento\Catalog\Model\ResourceModel\Product;
use Morozov\PgCompat\DB\Adapter\Pdo\Postgres;

/**
 * MySQL ignores spaces at the end of a text when it compares, so "sku " finds the product "sku". Stored SKUs never end
 * with a space: Magento trims them when it saves a product.
 */
class IgnoreTrailingSpacesInSku
{
    /**
     * Find a product also when the SKU ends with spaces, as MySQL does
     *
     * @param Product $subject
     * @param mixed $sku
     * @return array
     */
    public function beforeGetIdBySku(Product $subject, $sku): array
    {
        return [$subject->getConnection() instanceof Postgres ? rtrim((string) $sku, ' ') : $sku];
    }
}
