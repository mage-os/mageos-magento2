<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Cms\Block;

use Magento\Variable\Model\Config\CacheIdentity as ConfigIdentity;
use Magento\Variable\Model\Variable\CacheIdentity;
use Magento\Variable\Model\Variable\CacheTagCollector;

/**
 * Propagate variable dependencies even when a layout or directive enables CMS block HTML caching.
 */
trait VariableCacheTrait
{
    /** @var CacheTagCollector */
    private CacheTagCollector $cacheTagCollector;

    /** @var string[]|null */
    private ?array $variableTags = null;

    /**
     * Isolate tagged HTML from older readers during a rolling release or rollback.
     *
     * @return string
     */
    public function getCacheKey()
    {
        $key = parent::getCacheKey();
        if (!$this->getCacheLifetime()) {
            return $key;
        }
        return ($this->cacheTagCollector->isConfigEnabled() ? 'CMS_V3_' : 'CMS_V2_') . $key;
    }

    /**
     * Keep the tag list and HTML in the same entry so they expire together.
     *
     * @param string $data
     * @return $this|false
     */
    protected function _saveCache($data)
    {
        if ($this->variableTags) {
            $data = "\0" . implode(',', $this->variableTags) . "\0" . $data;
        }
        return parent::_saveCache($data);
    }

    /**
     * A cache hit skips filtering. Restore the identities for this block and any enclosing render.
     *
     * @return string
     */
    protected function _loadCache()
    {
        $this->variableTags = null;
        $data = parent::_loadCache();
        if ($this->variableTags === null
            && (str_starts_with($data, "\0" . CacheIdentity::PREFIX)
                || str_starts_with($data, "\0" . ConfigIdentity::PREFIX))
        ) {
            $end = strpos($data, "\0", 1);
            if ($end !== false) {
                $this->variableTags = explode(',', substr($data, 1, $end - 1));
                $this->cacheTagCollector->registerTags($this->variableTags);
                $data = substr($data, $end + 1);
            }
        }
        return $data;
    }
}
