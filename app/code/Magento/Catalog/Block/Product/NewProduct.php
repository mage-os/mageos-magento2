<?php
/**
 * Copyright 2013 Adobe
 * All Rights Reserved.
 */
namespace Magento\Catalog\Block\Product;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Customer\Model\Context as CustomerContext;

/**
 * New products block
 *
 * @SuppressWarnings(PHPMD.LongVariable)
 */
class NewProduct extends \Magento\Catalog\Block\Product\AbstractProduct implements
    \Magento\Framework\DataObject\IdentityInterface
{
    /**
     * Default value for products count that will be shown
     */
    public const DEFAULT_PRODUCTS_COUNT = 10;

    /**
     * Block cache tag
     */
    public const CACHE_TAG = 'cat_p_new';

    /** Bound additional page tags when a promotion covers a large part of the catalog. */
    private const MAX_CANDIDATES = 64;

    /** @var Collection|null */
    private ?Collection $candidates = null;

    /** @var string[]|null */
    private ?array $productIdentities = null;

    /**
     * @var int
     */
    protected $_productsCount;

    /**
     * @var \Magento\Framework\App\Http\Context
     */
    protected $httpContext;

    /**
     * @var \Magento\Catalog\Model\Product\Visibility
     */
    protected $_catalogProductVisibility;

    /**
     * @var \Magento\Catalog\Model\ResourceModel\Product\CollectionFactory
     */
    protected $_productCollectionFactory;

    /**
     * @param Context $context
     * @param \Magento\Catalog\Model\ResourceModel\Product\CollectionFactory $productCollectionFactory
     * @param \Magento\Catalog\Model\Product\Visibility $catalogProductVisibility
     * @param \Magento\Framework\App\Http\Context $httpContext
     * @param array $data
     */
    public function __construct(
        \Magento\Catalog\Block\Product\Context $context,
        \Magento\Catalog\Model\ResourceModel\Product\CollectionFactory $productCollectionFactory,
        \Magento\Catalog\Model\Product\Visibility $catalogProductVisibility,
        \Magento\Framework\App\Http\Context $httpContext,
        array $data = []
    ) {
        $this->_productCollectionFactory = $productCollectionFactory;
        $this->_catalogProductVisibility = $catalogProductVisibility;
        $this->httpContext = $httpContext;
        parent::__construct(
            $context,
            $data
        );
    }

    /**
     * Initialize block's cache
     *
     * @return void
     */
    protected function _construct()
    {
        parent::_construct();
        $this->addColumnCountLayoutDepend('empty', 6)
            ->addColumnCountLayoutDepend('1column', 5)
            ->addColumnCountLayoutDepend('2columns-left', 4)
            ->addColumnCountLayoutDepend('2columns-right', 4)
            ->addColumnCountLayoutDepend('3columns', 3);

        $this->addData(
            ['cache_lifetime' => 86400, 'cache_tags' => [\Magento\Catalog\Model\Product::CACHE_TAG]]
        );
    }

    /**
     * Separate tagged entries from plain HTML, including explicit widget keys during rolling upgrades.
     *
     * @return string
     */
    public function getCacheKey()
    {
        return 'NEW_PRODUCTS_V2_' . parent::getCacheKey();
    }

    /**
     * Get Key pieces for caching block content
     *
     * @return array
     */
    public function getCacheKeyInfo()
    {
        return [
           'CATALOG_PRODUCT_NEW',
           $this->_storeManager->getStore()->getId(),
           $this->_design->getDesignTheme()->getId(),
           $this->httpContext->getValue(CustomerContext::CONTEXT_GROUP),
           'template' => $this->getTemplate(),
           $this->getProductsCount()
        ];
    }

    /**
     * Prepare and return product collection
     *
     * @return \Magento\Catalog\Model\ResourceModel\Product\Collection|Object|\Magento\Framework\Data\Collection
     */
    protected function _getProductCollection()
    {
        $todayStartOfDayDate = $this->_localeDate->date()->setTime(0, 0, 0)->format('Y-m-d H:i:s');
        $todayEndOfDayDate = $this->_localeDate->date()->setTime(23, 59, 59)->format('Y-m-d H:i:s');

        /** @var $collection \Magento\Catalog\Model\ResourceModel\Product\Collection */
        $collection = $this->_productCollectionFactory->create();
        $collection->addStoreFilter()->addAttributeToFilter(
            'news_from_date',
            [
                'or' => [
                    0 => ['date' => true, 'to' => $todayEndOfDayDate],
                    1 => ['is' => new \Zend_Db_Expr('null')],
                ]
            ],
            'left'
        )->addAttributeToFilter(
            'news_to_date',
            [
                'or' => [
                    0 => ['date' => true, 'from' => $todayStartOfDayDate],
                    1 => ['is' => new \Zend_Db_Expr('null')],
                ]
            ],
            'left'
        )->addAttributeToFilter(
            [
                ['attribute' => 'news_from_date', 'is' => new \Zend_Db_Expr('not null')],
                ['attribute' => 'news_to_date', 'is' => new \Zend_Db_Expr('not null')],
            ]
        );

        $this->candidates = clone $collection;
        $collection->setVisibility($this->_catalogProductVisibility->getVisibleInCatalogIds());
        $collection = $this->_addProductAttributesAndPrices($collection)->addAttributeToSort(
            'news_from_date',
            'desc'
        )->setPageSize(
            $this->getProductsCount()
        )->setCurPage(
            1
        );

        return $collection;
    }

    /**
     * Include products that match the dates before price, visibility and stock filters hide them.
     *
     * Start with products that have a date row to avoid probing four EAV joins for every product.
     * Leave the original collection and its store fallback rules intact.
     *
     * @return string[]|null
     */
    private function getCandidateIds(): ?array
    {
        $candidates = $this->candidates;
        if (!$candidates || $candidates->isEnabledFlat()) {
            return null;
        }
        $entity = $candidates->getEntity();
        $linkField = $entity->getLinkField();
        $from = $entity->getAttribute('news_from_date');
        $to = $entity->getAttribute('news_to_date');
        $withDates = $candidates->getConnection()->select()
            ->from($from->getBackendTable(), [$linkField])
            ->where('attribute_id IN (?)', [$from->getId(), $to->getId()])
            ->where('store_id IN (?)', [0, $candidates->getStoreId()])
            ->where('value IS NOT NULL');
        $candidates->getSelect()->where('e.' . $linkField . ' IN (?)', $withDates);
        $ids = $candidates->getAllIds(self::MAX_CANDIDATES + 1);
        return count($ids) > self::MAX_CANDIDATES ? null : $ids;
    }

    /**
     * Prepare collection with new products
     *
     * @return \Magento\Framework\View\Element\AbstractBlock
     */
    protected function _beforeToHtml()
    {
        $this->setProductCollection($this->_getProductCollection());
        return parent::_beforeToHtml();
    }

    /**
     * Set how much product should be displayed at once.
     *
     * @param int $count
     * @return $this
     */
    public function setProductsCount($count)
    {
        $this->_productsCount = $count;
        return $this;
    }

    /**
     * Get how much products should be displayed at once.
     *
     * @return int
     */
    public function getProductsCount()
    {
        if (null === $this->_productsCount) {
            $this->_productsCount = self::DEFAULT_PRODUCTS_COUNT;
        }
        return $this->_productsCount;
    }

    /**
     * Return identifiers for produced content
     *
     * @return array
     */
    public function getIdentities()
    {
        if ($this->productIdentities !== null) {
            return $this->productIdentities;
        }

        $collection = $this->getProductCollection();
        if (!$collection) {
            return [self::CACHE_TAG];
        }

        $identities = [[self::CACHE_TAG]];
        $candidateIds = $this->getCandidateIds();
        if ($candidateIds === null) {
            // The recently added list and large promotions can admit any product in this store.
            $rootId = $this->_storeManager->getStore()->getRootCategoryId();
            // Older indexers still invalidate the category itself on listing changes.
            $identities[0][] = Category::CACHE_TAG . '_' . $rootId;
            $identities[0][] = Product::CACHE_PRODUCT_CATEGORY_TAG . '_' . $rootId;
        } else {
            foreach ($candidateIds as $id) {
                $identities[0][] = Product::CACHE_TAG . '_' . $id;
            }
        }
        if ($collection->isLoaded()) {
            foreach ($collection as $product) {
                $identities[] = $product->getIdentities();
            }
        }
        $this->productIdentities = array_values(array_unique(array_merge(...$identities)));
        return $this->productIdentities;
    }

    /**
     * Keep tags and HTML in one cache entry so they expire together.
     *
     * @param string $data
     * @return $this|false
     */
    protected function _saveCache($data)
    {
        return parent::_saveCache("\0" . implode(',', $this->getIdentities()) . "\0" . $data);
    }

    /**
     * A block cache hit skips product collection loading, but the page still needs its tags.
     *
     * @return string
     */
    protected function _loadCache()
    {
        $this->productIdentities = null;
        $this->candidates = null;
        $data = parent::_loadCache();
        if (str_starts_with($data, "\0")) {
            [, $tags, $data] = explode("\0", $data, 3);
            $this->productIdentities = explode(',', $tags);
        }
        return $data;
    }
}
