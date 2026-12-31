<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Csp\Model\Policy;

/**
 * A policy with a value that has already been rendered.
 */
class RenderedPolicy implements SimplePolicyInterface
{
    /**
     * @param string $id
     * @param string $value
     */
    public function __construct(
        private readonly string $id,
        private readonly string $value
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * @inheritDoc
     */
    public function getValue(): string
    {
        return $this->value;
    }
}
