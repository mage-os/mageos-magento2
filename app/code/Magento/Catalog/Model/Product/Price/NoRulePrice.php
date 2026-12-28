<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Product\Price;

/**
 * Keep the calculated product price on installations without catalog rules.
 */
class NoRulePrice implements RulePriceInterface
{
    /**
     * @inheritdoc
     */
    public function getRulePrice($date, $wId, $gId, $pId)
    {
        return false;
    }
}
