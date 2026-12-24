<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\UrlRewrite\Model;

/**
 * Generates the URL paths of an entity, such as a product
 *
 * The module of the entity injects its generator where URL rewrites are saved in the Admin. The methods depend on the
 * entity, so this interface only marks the classes.
 */
interface EntityUrlPathGeneratorInterface
{
}
