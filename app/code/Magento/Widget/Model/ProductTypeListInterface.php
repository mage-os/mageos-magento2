<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Widget\Model;

/**
 * Lists the product types whose pages can show a widget
 */
interface ProductTypeListInterface
{
    /**
     * Get the product types
     *
     * @return array<string, array> Data with at least a "label", keyed by type ID
     */
    public function getTypes();
}
