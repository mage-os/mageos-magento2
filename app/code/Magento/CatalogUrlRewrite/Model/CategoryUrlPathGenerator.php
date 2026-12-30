<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
namespace Magento\CatalogUrlRewrite\Model;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\Data\CategoryInterface;
use Magento\Catalog\Model\Category;

/**
 * Class for generation category url_path
 */
class CategoryUrlPathGenerator
{
    /**
     * Minimal category level that can be considered for generate path
     */
    public const MINIMAL_CATEGORY_LEVEL_FOR_PROCESSING = 3;

    /**
     * XML path for category url suffix
     */
    public const XML_PATH_CATEGORY_URL_SUFFIX = 'catalog/seo/category_url_suffix';

    /**
     * Cache for category rewrite suffix
     *
     * @var array
     */
    protected $categoryUrlSuffix = [];

    /**
     * @var \Magento\Framework\App\Config\ScopeConfigInterface
     */
    protected $scopeConfig;

    /**
     * @var \Magento\Store\Model\StoreManagerInterface
     */
    protected $storeManager;

    /**
     * @var CategoryRepositoryInterface
     */
    protected $categoryRepository;

    /**
     * Parent url paths by store and category, null while they are not cached
     *
     * @var string[]|null
     */
    private ?array $parentUrlPaths = null;

    /**
     * @param \Magento\Store\Model\StoreManagerInterface $storeManager
     * @param \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig
     * @param CategoryRepositoryInterface $categoryRepository
     */
    public function __construct(
        \Magento\Store\Model\StoreManagerInterface $storeManager,
        \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig,
        CategoryRepositoryInterface $categoryRepository
    ) {
        $this->storeManager = $storeManager;
        $this->scopeConfig = $scopeConfig;
        $this->categoryRepository = $categoryRepository;
    }

    /**
     * Read the url keys of each category's parents only once per store while the callback runs
     *
     * The callback must not save or move categories.
     *
     * @param callable $callback
     * @return mixed
     */
    public function executeWithParentUrlPathCache(callable $callback): mixed
    {
        $previous = $this->parentUrlPaths;
        $this->parentUrlPaths ??= [];
        try {
            return $callback();
        } finally {
            $this->parentUrlPaths = $previous;
        }
    }

    /**
     * Build category URL path
     *
     * @param \Magento\Catalog\Api\Data\CategoryInterface|\Magento\Framework\Model\AbstractModel $category
     * @param null|\Magento\Catalog\Api\Data\CategoryInterface|\Magento\Framework\Model\AbstractModel $parentCategory
     * @return string
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     */
    public function getUrlPath($category, $parentCategory = null)
    {
        if (in_array($category->getParentId(), [Category::ROOT_CATEGORY_ID, Category::TREE_ROOT_ID])) {
            return '';
        }

        if ($this->shouldReturnCurrentUrlPath($category)) {
            return $category->getUrlPath();
        }

        $path = $category->getUrlKey();
        if ($this->isNeedToGenerateUrlPathForParent($category)) {
            $parentCategory = $parentCategory === null ?
                $this->categoryRepository->get($category->getParentId(), $category->getStoreId()) : $parentCategory;
            $parentPath = $this->getUrlPath($parentCategory);
            $path = $parentPath === '' ? $path : $parentPath . '/' . $path;
        }
        return $path;
    }

    /**
     * Check if current category url path is valid to be returned
     *
     * @param CategoryInterface $category
     * @return bool
     */
    private function shouldReturnCurrentUrlPath(CategoryInterface $category): bool
    {
        $path = $category->getUrlPath();
        if ($path !== null && !$category->dataHasChangedFor('url_key') && !$category->dataHasChangedFor('parent_id')) {
            $parentPath = $this->getParentUrlPathFromUrlKeys($category);
            if (strlen($parentPath) && str_contains($path, $parentPath) !== false) {
                return true;
            }
        }
        if (empty($category->getUrlKey())) {
            return true;
        }
        return false;
    }

    /**
     * Define whether we should generate URL path for parent
     *
     * @param \Magento\Catalog\Model\Category $category
     * @return bool
     */
    protected function isNeedToGenerateUrlPathForParent($category)
    {
        return $category->isObjectNew() || $category->getLevel() >= self::MINIMAL_CATEGORY_LEVEL_FOR_PROCESSING;
    }

    /**
     * Get category url path
     *
     * @param \Magento\Catalog\Model\Category $category
     * @param int $storeId
     * @return string
     */
    public function getUrlPathWithSuffix($category, $storeId = null)
    {
        if ($storeId === null) {
            $storeId = $category->getStoreId();
        }
        return $this->getUrlPath($category) . $this->getCategoryUrlSuffix($storeId);
    }

    /**
     * Retrieve category rewrite suffix for store
     *
     * @param int $storeId
     * @return string
     */
    protected function getCategoryUrlSuffix($storeId = null)
    {
        if ($storeId === null) {
            $storeId = $this->storeManager->getStore()->getId();
        }
        if (!isset($this->categoryUrlSuffix[$storeId])) {
            $this->categoryUrlSuffix[$storeId] = $this->scopeConfig->getValue(
                self::XML_PATH_CATEGORY_URL_SUFFIX,
                \Magento\Store\Model\ScopeInterface::SCOPE_STORE,
                $storeId
            );
        }
        return $this->categoryUrlSuffix[$storeId];
    }

    /**
     * Get canonical category url
     *
     * @param \Magento\Catalog\Model\Category $category
     * @return string
     */
    public function getCanonicalUrlPath($category)
    {
        return 'catalog/category/view/id/' . $category->getId();
    }

    /**
     * Generate category url key
     *
     * @param \Magento\Catalog\Model\Category $category
     * @return string
     */
    public function getUrlKey($category)
    {
        $urlKey = $category->getUrlKey();
        return $category->formatUrlKey($urlKey === '' || $urlKey === null ? $category->getName() : $urlKey);
    }

    /**
     * Get the parent url path based on custom scoped url keys, from the cache if it is enabled
     *
     * @param CategoryInterface $category
     * @return string
     */
    private function getParentUrlPathFromUrlKeys(CategoryInterface $category): string
    {
        if ($this->parentUrlPaths === null) {
            return $this->generateParentUrlPathFromUrlKeys($category);
        }
        $cacheKey = implode('|', [$category->getStoreId(), $category->getId(), $category->getPath()]);

        return $this->parentUrlPaths[$cacheKey] ??= $this->generateParentUrlPathFromUrlKeys($category);
    }

    /**
     * Generate a parent url path based on custom scoped url keys
     *
     * @param CategoryInterface $category
     * @return string
     */
    private function generateParentUrlPathFromUrlKeys(CategoryInterface $category): string
    {
        $storeId = $category->getStoreId();
        $currentStore = $this->storeManager->getStore();
        $this->storeManager->setCurrentStore($storeId);

        $parentPath = [];
        foreach ($category->getParentCategories() as $parentCategory) {
            if ($parentCategory->getUrlKey() && (int)$category->getId() !== (int)$parentCategory->getId()) {
                $parentPath[] = $parentCategory->getUrlKey();
            }
        }

        $this->storeManager->setCurrentStore($currentStore);
        return implode('/', $parentPath);
    }
}
