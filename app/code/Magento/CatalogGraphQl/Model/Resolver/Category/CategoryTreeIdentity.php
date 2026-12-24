<?php
/**
 * Copyright 2019 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogGraphQl\Model\Resolver\Category;

use Magento\Catalog\Model\Product;
use Magento\Framework\GraphQl\Query\Resolver\IdentityInterface;

/**
 * Identity for resolved category
 */
class CategoryTreeIdentity implements IdentityInterface
{
    /** @var string */
    private $cacheTag = \Magento\Catalog\Model\Category::CACHE_TAG;

    /**
     * Get category ID from resolved data
     *
     * @param array $resolvedData
     * @return string[]
     */
    public function getIdentities(array $resolvedData): array
    {
        return empty($resolvedData['id']) ?
            [] : [
                $this->cacheTag,
                sprintf('%s_%s', $this->cacheTag, $resolvedData['id']),
                sprintf('%s_%s', Product::CACHE_PRODUCT_CATEGORY_TAG, $resolvedData['id'])
            ];
    }
}
