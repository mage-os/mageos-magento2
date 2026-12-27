<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\TaxClass\Model;

/**
 * Assignment checks contributed by modules that manage tax classes.
 */
class TypePool
{
    /**
     * @param string[] $types
     */
    public function __construct(private readonly array $types = [])
    {
    }

    /**
     * Return checker class names keyed by tax class type.
     *
     * @return array<string, string>
     */
    public function getTypes(): array
    {
        return $this->types;
    }
}
