<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\ObjectManager\Attribute;

use Attribute;

/**
 * Preserve an extension's parameter type in generated code even when its package is absent.
 *
 * Constructor parameters must have a null default and a local fallback. Required constructor
 * arguments still have to resolve. A method caller always supplies the declared type.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
class OptionalDependency
{
}
