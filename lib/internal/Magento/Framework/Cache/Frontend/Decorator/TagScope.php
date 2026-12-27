<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Cache\Frontend\Decorator;

use Magento\Framework\Cache\CacheConstants;
use Magento\Framework\Cache\Frontend\Adapter\Symfony;
use Magento\Framework\Cache\Frontend\Adapter\SymfonyAdapters\GenericTagAdapter;

/**
 * Cache frontend decorator that limits the cleaning scope within a tag
 *
 * @api
 * @since 100.0.2
 */
class TagScope extends \Magento\Framework\Cache\Frontend\Decorator\Bare
{
    /**
     * Tag to associate cache entries with
     *
     * @var string
     */
    private $_tag;

    /**
     * @var bool|null
     */
    private ?bool $useScopedVersions = null;

    /**
     * @param \Magento\Framework\Cache\FrontendInterface $frontend
     * @param string $tag Cache tag name
     */
    public function __construct(\Magento\Framework\Cache\FrontendInterface $frontend, $tag)
    {
        parent::__construct($frontend);
        $this->_tag = $tag;
    }

    /**
     * Retrieve cache tag name
     *
     * @return string
     */
    public function getTag()
    {
        return $this->_tag;
    }

    /**
     * @inheritDoc
     *
     * Enforce marking with a tag
     */
    public function save($data, $identifier, array $tags = [], $lifeTime = null)
    {
        if ($this->usesScopedVersions()) {
            $tags = GenericTagAdapter::withScope($tags, $this->getTag());
        } else {
            $tags[] = $this->getTag();
        }
        return parent::save($data, $identifier, $tags, $lifeTime);
    }

    /**
     * @inheritDoc
     *
     * Limit the cleaning scope within a tag
     *
     * Indexed adapters intersect tags. Generic pools use a separate version for each scoped dependency.
     */
    public function clean($mode = CacheConstants::CLEANING_MODE_ALL, array $tags = [])
    {
        if ($this->usesScopedVersions()) {
            if ($mode === CacheConstants::CLEANING_MODE_ALL) {
                return parent::clean(CacheConstants::CLEANING_MODE_MATCHING_ANY_TAG, [$this->getTag()]);
            }
            if ($mode === CacheConstants::CLEANING_MODE_MATCHING_ANY_TAG
                || ($mode === CacheConstants::CLEANING_MODE_MATCHING_TAG && count($tags) === 1)
            ) {
                return $tags && parent::clean(
                    CacheConstants::CLEANING_MODE_MATCHING_ANY_TAG,
                    GenericTagAdapter::withScope($tags, $this->getTag())
                );
            }
        }
        if ($mode == CacheConstants::CLEANING_MODE_MATCHING_ANY_TAG) {
            // Same as Zend: Loop through tags and clean each with scope
            $result = false;
            foreach ($tags as $tag) {
                if (parent::clean(CacheConstants::CLEANING_MODE_MATCHING_TAG, [$tag, $this->getTag()])) {
                    $result = true;
                }
            }
        } else {
            if ($mode == CacheConstants::CLEANING_MODE_ALL) {
                $mode = CacheConstants::CLEANING_MODE_MATCHING_TAG;
                $tags = [$this->getTag()];
            } else {
                $tags[] = $this->getTag();
            }
            $result = parent::clean($mode, $tags);
        }
        return $result;
    }

    /**
     * Indexed frontends can intersect tags directly. Generic pools only support invalidating their union.
     *
     * @return bool
     */
    private function usesScopedVersions(): bool
    {
        if ($this->useScopedVersions === null) {
            $frontend = $this->_getFrontend();
            while ($frontend instanceof Bare) {
                $frontend = $frontend->_getFrontend();
            }
            $this->useScopedVersions = $frontend instanceof Symfony && $frontend->usesScopedTagVersions();
        }
        return $this->useScopedVersions;
    }
}
