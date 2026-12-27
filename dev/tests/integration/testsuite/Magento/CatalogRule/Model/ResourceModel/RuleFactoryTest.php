<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CatalogRule\Model\ResourceModel;

use Magento\Catalog\Model\Product\Price\NoRulePrice;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Verify the factory used by the product price model across both installations.
 */
class RuleFactoryTest extends TestCase
{
    public function testCatalogRuleResource(): void
    {
        $factory = Bootstrap::getObjectManager()->get(RuleFactory::class);
        self::assertInstanceOf(Rule::class, $factory->create());
    }

    public function testCustomFactoryTarget(): void
    {
        $factory = Bootstrap::getObjectManager()->create(RuleFactory::class, ['instanceName' => NoRulePrice::class]);
        self::assertFalse($factory->create()->getRulePrice(new \DateTimeImmutable(), 1, 0, 1));
    }
}
