<?php
/**
 * Copyright 2023 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Pricing\Price;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Eav\Model\Entity\Collection\AbstractCollection;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Framework\Module\Manager;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Session\SessionManagerInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;

class SpecialPriceBulkResolver implements SpecialPriceBulkResolverInterface, ArgumentInterface
{
    /**
     * @var ResourceConnection
     */
    private ResourceConnection $resource;

    /**
     * @var MetadataPool
     */
    private MetadataPool $metadataPool;

    /**
     * @var SessionManagerInterface
     */
    private SessionManagerInterface $customerSession;

    /**
     * @var StoreManagerInterface
     */
    private StoreManagerInterface $storeManager;

    /**
     * @var Manager
     */
    private Manager $moduleManager;

    /**
     * @param ResourceConnection $resource
     * @param MetadataPool $metadataPool
     * @param SessionManagerInterface $customerSession
     * @param StoreManagerInterface $storeManager
     * @param Manager|null $moduleManager
     */
    public function __construct(
        ResourceConnection $resource,
        MetadataPool $metadataPool,
        SessionManagerInterface $customerSession,
        StoreManagerInterface $storeManager,
        ?Manager $moduleManager = null
    ) {
        $this->resource = $resource;
        $this->metadataPool = $metadataPool;
        $this->customerSession = $customerSession;
        $this->storeManager = $storeManager;
        $this->moduleManager = $moduleManager ?? ObjectManager::getInstance()->get(Manager::class);
    }

    /**
     * Determines if blocks have special prices
     *
     * @param int $storeId
     * @param AbstractCollection|null $productCollection
     * @return array
     * @throws \Exception
     */
    public function generateSpecialPriceMap(int $storeId, ?AbstractCollection $productCollection): array
    {
        $ids = $productCollection?->getAllIds();
        if (!$ids) {
            return [];
        }
        $websiteId = $this->storeManager->getStore($storeId)->getWebsiteId();
        $linkField = $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField();
        $connection = $this->resource->getConnection();
        $select = $connection->select()->from(['e' => $this->resource->getTableName('catalog_product_entity')]);
        $hasLinks = $this->joinConfigurableProducts($select, $linkField);
        $priceId = $hasLinks ? 'COALESCE(link.product_id, e.entity_id)' : 'e.entity_id';
        $select
            ->joinLeft(
                ['price' => $this->resource->getTableName('catalog_product_index_price')],
                'price.entity_id = ' . $priceId . ' AND price.website_id = ' . $websiteId .
                ' AND price.customer_group_id = ' . $this->customerSession->getCustomerGroupId()
            )
            ->where('e.entity_id IN (?)', $ids)
            ->columns(
                [
                    $hasLinks ? 'link.product_id' : 'e.entity_id AS product_id',
                    '(price.final_price < price.price) AS hasSpecialPrice',
                    'e.' . $linkField . ' AS identifier',
                    'e.entity_id'
                ]
            );
        $data = $connection->fetchAll($select);
        $map = [];
        foreach ($data as $specialPriceInfo) {
            if (!isset($map[$specialPriceInfo['entity_id']])) {
                $map[$specialPriceInfo['entity_id']] = (bool) $specialPriceInfo['hasSpecialPrice'];
            } else {
                if ($specialPriceInfo['hasSpecialPrice'] > $map[$specialPriceInfo['entity_id']]) {
                    $map[$specialPriceInfo['entity_id']] = true;
                }
            }

        }

        return $map;
    }

    /**
     * Join child prices only when the module that owns the link table is enabled.
     *
     * @param Select $select
     * @param string $linkField
     * @return bool
     */
    private function joinConfigurableProducts(Select $select, string $linkField): bool
    {
        if (!$this->moduleManager->isEnabled('Magento_ConfigurableProduct')) {
            return false;
        }
        $select
            ->joinLeft(
                ['link' => $this->resource->getTableName('catalog_product_super_link')],
                'link.parent_id = e.' . $linkField
            )
            ->joinLeft(
                ['product_website' => $this->resource->getTableName('catalog_product_website')],
                'product_website.product_id = link.product_id'
            );
        return true;
    }
}
