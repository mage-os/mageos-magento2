<?php
/**
 * Copyright 2016 Adobe
 * All Rights Reserved.
 */

namespace Magento\Catalog\Block\Category\Plugin;

use Magento\Catalog\Pricing\Price\TaxRateIdsInterface;
use Magento\Customer\Model\Session;
use Magento\Framework\App\ScopeResolverInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Pricing\Render\PriceBox;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

class PriceBoxTags
{
    /**
     * @var TimezoneInterface
     */
    protected $dateTime;

    /**
     * @var \Magento\Customer\Model\Session
     */
    protected $customerSession;

    /**
     * @var PriceCurrencyInterface
     */
    private $priceCurrency;

    /**
     * @var ScopeResolverInterface
     */
    private $scopeResolver;

    /**
     * @var TaxRateIdsInterface
     */
    private $taxRateIds;

    /**
     * PriceBoxTags constructor.
     * @param PriceCurrencyInterface $priceCurrency
     * @param TimezoneInterface $dateTime
     * @param ScopeResolverInterface $scopeResolver
     * @param Session $customerSession
     * @param TaxRateIdsInterface|null $taxRateIds
     */
    public function __construct(
        PriceCurrencyInterface $priceCurrency,
        TimezoneInterface $dateTime,
        ScopeResolverInterface $scopeResolver,
        Session $customerSession,
        ?TaxRateIdsInterface $taxRateIds = null
    ) {
        $this->taxRateIds = $taxRateIds
            ?? \Magento\Framework\App\ObjectManager::getInstance()->get(TaxRateIdsInterface::class);
        $this->dateTime = $dateTime;
        $this->customerSession = $customerSession;
        $this->priceCurrency = $priceCurrency;
        $this->scopeResolver = $scopeResolver;
    }

    /**
     * @param PriceBox $subject
     * @param string $result
     * @return string
     */
    public function afterGetCacheKey(PriceBox $subject, $result)
    {
        $scopeId = $this->scopeResolver->getScope()->getId();
        return implode(
            '-',
            [
                $result,
                $this->priceCurrency->getCurrency()->getCode(),
                $this->dateTime->scopeDate($scopeId)->format('Ymd'),
                $scopeId,
                $this->customerSession->getCustomerGroupId(),
                implode('_', $this->taxRateIds->getRateIds($subject, $this->customerSession, $scopeId)),
            ]
        );
    }
}
