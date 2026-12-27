<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Code\Test\Unit\Generator\_files;

use Magento\Framework\ObjectManager\Attribute\OptionalDependency;

/**
 * Parameter types intentionally supplied by a package outside this fixture.
 */
class OptionalDependencySample
{
    /**
     * @param \MissingProvider\Service|null $service
     */
    public function __construct(#[OptionalDependency] ?\MissingProvider\Service $service = null)
    {
    }

    /**
     * @param \MissingProvider\Model $model
     * @return void
     */
    public function setModel(#[OptionalDependency] \MissingProvider\Model $model): void
    {
    }
}
