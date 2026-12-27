<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Indexer;

use Magento\Catalog\Model\Indexer\Category\Product;
use Magento\Catalog\Model\Indexer\Product\Category as ProductCategoryIndexer;
use Magento\Catalog\Model\Indexer\Product\Price\Processor as PriceIndexProcessor;

/**
 * Indexes affected when catalog data moves from store to website scope.
 */
class StoreScopeIndexers
{
    /**
     * @param string[] $additionalIndexers
     */
    public function __construct(private readonly array $additionalIndexers = [])
    {
    }

    /**
     * Include indexers contributed by installed modules.
     *
     * @return string[]
     */
    public function getIds(): array
    {
        return [
            Product::INDEXER_ID,
            ProductCategoryIndexer::INDEXER_ID,
            PriceIndexProcessor::INDEXER_ID,
            ...array_values($this->additionalIndexers),
        ];
    }
}
