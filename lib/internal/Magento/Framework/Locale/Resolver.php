<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
namespace Magento\Framework\Locale;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;

/**
 * Manages locale config information.
 */
#[\Magento\Framework\ObjectManager\Attribute\NonLazy]
class Resolver implements ResolverInterface, ResetAfterRequestInterface
{
    /**
     * Resolver default locale
     */
    public const DEFAULT_LOCALE = 'en_US';

    /**
     * Default locale code
     *
     * @var string
     */
    protected $defaultLocale;

    /**
     * @var string
     */
    protected $scopeType;

    /**
     * Locale code
     *
     * @var string
     */
    protected $locale;

    /**
     * @var ScopeConfigInterface
     */
    protected $scopeConfig;

    /**
     * Emulated locales stack
     *
     * @var array
     */
    protected $emulatedLocales = [];

    /**
     * @var string
     */
    private $defaultLocalePath;

    /**
     * @var DeploymentConfig
     */
    private $deploymentConfig;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param string $defaultLocalePath
     * @param string $scopeType
     * @param mixed $locale
     * @param DeploymentConfig|null $deploymentConfig
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        $defaultLocalePath,
        $scopeType,
        $locale = null,
        ?DeploymentConfig $deploymentConfig = null
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->defaultLocalePath = $defaultLocalePath;
        $this->scopeType = $scopeType;
        $this->deploymentConfig = $deploymentConfig ?: ObjectManager::getInstance()->get(DeploymentConfig::class);
        // Without an explicit locale, getLocale() resolves it on first use: reading the store configuration here
        // would make every class that depends on the resolver impossible to create while there is no store data
        if ($locale !== null) {
            $this->setLocale($locale);
        }
    }

    /**
     * @inheritdoc
     */
    public function getDefaultLocalePath()
    {
        return $this->defaultLocalePath;
    }

    /**
     * @inheritdoc
     */
    public function setDefaultLocale($locale)
    {
        $this->defaultLocale = $locale;
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function getDefaultLocale()
    {
        if (!$this->defaultLocale) {
            $locale = false;
            if ($this->deploymentConfig->isAvailable() && $this->deploymentConfig->isDbAvailable()) {
                $locale = $this->scopeConfig->getValue($this->getDefaultLocalePath(), $this->scopeType);
            }
            if (!$locale) {
                $locale = self::DEFAULT_LOCALE;
            }
            $this->defaultLocale = $locale;
        }
        return $this->defaultLocale;
    }

    /**
     * @inheritdoc
     */
    public function setLocale($locale = null)
    {
        if ($locale !== null && is_string($locale)) {
            $this->locale = $locale;
        } else {
            $this->locale = $this->getDefaultLocale();
        }
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function getLocale()
    {
        if ($this->locale === null) {
            $this->setLocale();
        }
        return $this->locale;
    }

    /**
     * @inheritdoc
     */
    public function emulate($scopeId)
    {
        $result = null;
        if ($scopeId) {
            $this->emulatedLocales[] = $this->getLocale();
            $this->locale = $this->scopeConfig->getValue(
                $this->getDefaultLocalePath(),
                $this->scopeType,
                $scopeId
            );
            $result = $this->locale;
        } else {
            $this->emulatedLocales[] = false;
        }
        return $result;
    }

    /**
     * @inheritdoc
     */
    public function revert()
    {
        $result = null;
        $localeCode = array_pop($this->emulatedLocales);
        if ($localeCode) {
            $this->locale = $localeCode;
            $result = $this->locale;
        }
        return $result;
    }

    /**
     * @inheritDoc
     */
    public function _resetState(): void
    {
        while (!empty($this->emulatedLocales)) {
            $this->revert();
        }
        // Read the locale again on first use, for the store of the next request
        $this->locale = null;
        $this->defaultLocale = null;
    }
}
