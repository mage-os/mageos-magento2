<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Product\Configuration\Item\Option;

/**
 * No previously uploaded option can be recovered without a cart.
 */
class MissingOption implements StoredOptionInterface
{
    /**
     * @inheritdoc
     */
    public function load($modelId, $field = null)
    {
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function getValue()
    {
        return null;
    }
}
