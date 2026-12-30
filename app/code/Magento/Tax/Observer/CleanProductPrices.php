<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Tax\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Tax\Model\ProductPriceCache;

/**
 * Refresh catalog prices for tax rules, rates and storefront tax settings.
 */
class CleanProductPrices implements ObserverInterface
{
    /**
     * Settings that change catalog prices. Those for the cart, sales documents and emails do not.
     */
    private const PRICE_SETTINGS = '#^tax/(?:(?:classes|calculation|defaults|display)/'
        . '|weee/(?:enable|display|display_list|apply_vat)$)#';

    /**
     * @param ProductPriceCache $priceCache
     */
    public function __construct(private readonly ProductPriceCache $priceCache)
    {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer): void
    {
        $event = $observer->getEvent();
        $paths = $event->getData('changed_paths');
        if (is_array($paths) && !preg_grep(self::PRICE_SETTINGS, $paths)) {
            return;
        }

        $rate = $event->getData('rate');
        $this->priceCache->invalidate($rate ? (int)$rate->getId() : null);
    }
}
