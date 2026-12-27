<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Search\Model;

/**
 * Default collection for installations without a search results provider.
 */
class EmptySearchCollection extends \EmptyIterator implements SearchCollectionInterface
{
    /**
     * @inheritDoc
     */
    public function addSearchFilter($term)
    {
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function count(): int
    {
        return 0;
    }
}
