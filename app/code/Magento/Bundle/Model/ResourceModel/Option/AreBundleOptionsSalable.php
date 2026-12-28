<?php
/**
 * Copyright 2022 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Bundle\Model\ResourceModel\Option;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status as ProductStatus;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;

class AreBundleOptionsSalable
{
    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var MetadataPool
     */
    private $metadataPool;

    /**
     * @var ProductAttributeRepositoryInterface
     */
    private $productAttributeRepository;

    /**
     * @param ResourceConnection $resourceConnection
     * @param MetadataPool $metadataPool
     * @param ProductAttributeRepositoryInterface $productAttributeRepository
     */
    public function __construct(
        ResourceConnection $resourceConnection,
        MetadataPool $metadataPool,
        ProductAttributeRepositoryInterface $productAttributeRepository
    ) {
        $this->resourceConnection = $resourceConnection;
        $this->metadataPool = $metadataPool;
        $this->productAttributeRepository = $productAttributeRepository;
    }

    /**
     * Check are bundle product options salable
     *
     * @param int $entityId
     * @param int $storeId
     * @return bool
     */
    public function execute(int $entityId, int $storeId): bool
    {
        $linkField = $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField();
        $connection = $this->resourceConnection->getConnection();
        $optionsSaleabilitySelect = $connection->select()
            ->from(
                ['parent_products' => $this->resourceConnection->getTableName('catalog_product_entity')],
                []
            )->joinInner(
                ['bundle_options' => $this->resourceConnection->getTableName('catalog_product_bundle_option')],
                "bundle_options.parent_id = parent_products.{$linkField}",
                []
            )->joinInner(
                ['bundle_selections' => $this->resourceConnection->getTableName('catalog_product_bundle_selection')],
                'bundle_selections.option_id = bundle_options.option_id',
                []
            )->joinInner(
                ['child_products' => $this->resourceConnection->getTableName('catalog_product_entity')],
                'child_products.entity_id = bundle_selections.product_id',
                []
            )->joinInner(
                ['child_stock_item' => $this->resourceConnection->getTableName('cataloginventory_stock_item')],
                'child_stock_item.product_id = child_products.entity_id',
                []
            )->group(
                ['bundle_options.parent_id', 'bundle_options.option_id']
            )->where(
                'parent_products.entity_id = ?',
                $entityId
            );
        $statusAttr = $this->productAttributeRepository->get(ProductInterface::STATUS);
        $optionsSaleabilitySelect->joinInner(
            ['child_status_global' => $statusAttr->getBackendTable()],
            "child_status_global.{$linkField} = child_products.{$linkField}"
            . " AND child_status_global.attribute_id = {$statusAttr->getAttributeId()}"
            . " AND child_status_global.store_id = 0",
            []
        )->joinLeft(
            ['child_status_store' => $statusAttr->getBackendTable()],
            "child_status_store.{$linkField} = child_products.{$linkField}"
            . " AND child_status_store.attribute_id = {$statusAttr->getAttributeId()}"
            . " AND child_status_store.store_id = {$storeId}",
            []
        );
        $childStatus = $connection->getIfNullSql('child_status_store.value', 'child_status_global.value');
        // No ELSE branch: a null status stays null, matching MAX(IFNULL(...) != disabled).
        $isOptionSalableExpr = new \Zend_Db_Expr(
            sprintf(
                'MAX(CASE WHEN %1$s != %2$s THEN 1 WHEN %1$s = %2$s THEN 0 END)',
                $childStatus,
                ProductStatus::STATUS_DISABLED
            )
        );
        $isRequiredOptionUnsalable = $connection->getCheckSql(
            'required = 1 AND ' . $isOptionSalableExpr . ' = 0',
            '1',
            '0'
        );

        $hasMinRequiredQuantity = $connection->getCheckSql(
            'required = 1 AND manage_stock = 1 AND selection_can_change_qty = 0',
            $this->toNumber('(qty >= bundle_selections.selection_qty OR backorders > 0) AND is_in_stock = 1'),
            '1'
        );

        $requiredInStock = $connection->getCheckSql(
            'required = 1 AND manage_stock = 1 AND selection_can_change_qty = 1',
            $this->toNumber('(qty >= 0 OR backorders > 0) AND is_in_stock = 1'),
            '1'
        );

        $optionsSaleabilitySelect->columns([
            'required' => 'bundle_options.required',
            'is_salable' => $isOptionSalableExpr,
            'is_required_and_unsalable' => $isRequiredOptionUnsalable,
            'has_min_required_quantity' => $hasMinRequiredQuantity,
            'required_in_stock' => $requiredInStock
        ]);

        $select = $connection->select()->from(
            $optionsSaleabilitySelect,
            [$connection->getCheckSql(
                '(MAX(is_salable) = 1 AND MAX(is_required_and_unsalable) = 0)' .
                'AND MIN(required_in_stock) = 1 AND MIN(has_min_required_quantity) = 1',
                '1',
                '0'
            )]
        );

        $isSalable = $connection->fetchOne($select);
        return (bool) $isSalable;
    }

    /**
     * Turn a condition into 1, 0 or null; not every database treats a condition as a number
     *
     * @param string $condition
     * @return string
     */
    private function toNumber(string $condition): string
    {
        return sprintf('CASE WHEN %1$s THEN 1 WHEN NOT (%1$s) THEN 0 END', $condition);
    }
}
