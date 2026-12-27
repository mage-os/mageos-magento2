<?php
/**
 * Copyright 2016 Adobe
 * All Rights Reserved.
 */

namespace Magento\Catalog\Helper;

/**
 * Default Category helper
 */
class DefaultCategory
{
    /**
     * @var int
     */
    private $defaultCategoryId = 2;

    /**
     * Return the default root category ID.
     *
     * @return int
     */
    public function getId()
    {
        return $this->defaultCategoryId;
    }
}
