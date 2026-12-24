<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Ui\Component\Listing\Columns;

use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\Collection as ProductCollection;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;

/**
 * Show the names of categories assigned to the products on the current grid page.
 */
class Categories extends Column
{
    /**
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param CategoryCollectionFactory $categoryCollectionFactory
     * @param array $components
     * @param array $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly CategoryCollectionFactory $categoryCollectionFactory,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    /**
     * @inheritdoc
     */
    public function prepareDataSource(array $dataSource): array
    {
        if (empty($dataSource['data']['items'])) {
            return $dataSource;
        }

        /** @var ProductCollection $products */
        $products = $this->getContext()->getDataProvider()->getCollection();
        $products->addCategoryIds();
        $categoryIds = array_unique(array_merge(...$products->getColumnValues('category_ids')));
        $names = [];
        if ($categoryIds) {
            $categories = $this->categoryCollectionFactory->create()
                ->setStoreId($products->getStoreId())
                ->addIdFilter($categoryIds)
                ->addNameToResult();
            foreach ($categories as $category) {
                $names[$category->getId()] = $category->getName();
            }
        }

        foreach ($dataSource['data']['items'] as &$item) {
            $labels = [];
            $product = $products->getItemById($item['entity_id']);
            foreach ($product->getCategoryIds() as $categoryId) {
                if (isset($names[$categoryId])) {
                    $labels[] = $names[$categoryId];
                }
            }
            sort($labels, SORT_NATURAL | SORT_FLAG_CASE);
            $item[$this->getName()] = implode(', ', $labels);
        }
        return $dataSource;
    }
}
