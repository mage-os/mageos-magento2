<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Product\Configuration\Item\Option;

/**
 * An item option that the legacy file option parser can retrieve by id.
 */
interface StoredOptionInterface extends OptionInterface
{
    /**
     * Load a saved cart item option.
     *
     * @param int|string $modelId
     * @param string|null $field
     * @return $this
     */
    public function load($modelId, $field = null);
}
