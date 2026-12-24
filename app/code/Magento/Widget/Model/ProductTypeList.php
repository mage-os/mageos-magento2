<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Widget\Model;

/**
 * Collects the product types from the modules that have products
 *
 * They add their list in di.xml. Without one, widgets can't be assigned to product pages.
 */
class ProductTypeList implements ProductTypeListInterface
{
    /**
     * @var ProductTypeListInterface[]
     */
    private array $lists;

    /**
     * @param ProductTypeListInterface[] $lists
     */
    public function __construct(array $lists = [])
    {
        $this->lists = $lists;
    }

    /**
     * @inheritDoc
     */
    public function getTypes(): array
    {
        $types = [];
        foreach ($this->lists as $list) {
            $types += $list->getTypes();
        }

        return $types;
    }
}
