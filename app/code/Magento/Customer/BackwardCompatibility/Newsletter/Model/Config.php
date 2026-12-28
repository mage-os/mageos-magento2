<?php
/**
 * Copyright 2019 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Newsletter\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Newsletter configuration model
 */
class Config
{
    /**
     * Configuration path to newsletter active setting
     */
    private const XML_PATH_NEWSLETTER_ACTIVE = 'newsletter/general/active';

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * Config constructor.
     *
     * @param ScopeConfigInterface $scopeConfig
     * @param string $subscriberResource
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        private readonly string $subscriberResource = \Magento\Customer\Model\ResourceModel\Subscriber::class
    ) {
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * Use the queue-aware subscriber resource when the newsletter module supplies it.
     *
     * @return string
     */
    public function getSubscriberResource(): string
    {
        return $this->subscriberResource;
    }

    /**
     * Returns newsletter's enabled status
     *
     * @param string $scopeType
     * @return bool
     */
    public function isActive(string $scopeType = ScopeConfigInterface::SCOPE_TYPE_DEFAULT): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_NEWSLETTER_ACTIVE, $scopeType);
    }
}
