<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backend\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Root categories for the store form
 *
 * Modules that have categories add their source in di.xml. Without one, stores have no root category to choose.
 */
class StoreRootCategory implements OptionSourceInterface
{
    /**
     * @var OptionSourceInterface[]
     */
    private array $sources;

    /**
     * @param OptionSourceInterface[] $sources
     */
    public function __construct(array $sources = [])
    {
        $this->sources = $sources;
    }

    /**
     * @inheritDoc
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->sources as $source) {
            $options[] = $source->toOptionArray();
        }

        return array_merge([], ...$options);
    }
}
