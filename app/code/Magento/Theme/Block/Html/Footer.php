<?php
/**
 * Copyright 2013 Adobe
 * All Rights Reserved.
 */
namespace Magento\Theme\Block\Html;

/**
 * Html page footer block
 *
 * @api
 * @since 100.0.2
 */
class Footer extends \Magento\Framework\View\Element\Template implements \Magento\Framework\DataObject\IdentityInterface
{
    /**
     * Cache tag of the CMS blocks in Magento_Cms, which this module doesn't require
     *
     * @see \Magento\Cms\Model\Block::CACHE_TAG
     */
    private const CMS_BLOCK_CACHE_TAG = 'cms_b';

    /**
     * Context value for the login state in Magento_Customer, which this module doesn't require
     *
     * @see \Magento\Customer\Model\Context::CONTEXT_AUTH
     */
    private const CONTEXT_CUSTOMER_LOGGED_IN = 'customer_logged_in';

    /**
     * Copyright information
     *
     * @var string
     */
    protected $_copyright;

    /**
     * Miscellaneous HTML information
     *
     * @var string
     */
    private $miscellaneousHtml;

    /**
     * @var \Magento\Framework\App\Http\Context
     */
    protected $httpContext;

    /**
     * @param \Magento\Framework\View\Element\Template\Context $context
     * @param \Magento\Framework\App\Http\Context $httpContext
     * @param array $data
     */
    public function __construct(
        \Magento\Framework\View\Element\Template\Context $context,
        \Magento\Framework\App\Http\Context $httpContext,
        array $data = []
    ) {
        $this->httpContext = $httpContext;
        parent::__construct($context, $data);
    }

    /**
     * Set footer data
     *
     * @return void
     */
    protected function _construct()
    {
        $this->addData(
            [
                'cache_tags' => [\Magento\Store\Model\Store::CACHE_TAG, self::CMS_BLOCK_CACHE_TAG],
            ]
        );
    }

    /**
     * Get cache key informative items
     *
     * @return array
     */
    public function getCacheKeyInfo()
    {
        return [
            'PAGE_FOOTER',
            $this->_storeManager->getStore()->getId(),
            (int)$this->_storeManager->getStore()->isCurrentlySecure(),
            $this->_design->getDesignTheme()->getId(),
            $this->httpContext->getValue(self::CONTEXT_CUSTOMER_LOGGED_IN),
            $this->getTemplateFile(),
            'template' => $this->getTemplate()
        ];
    }

    /**
     * Retrieve copyright information
     *
     * @return string
     */
    public function getCopyright()
    {
        if (!$this->_copyright) {
            $this->_copyright = $this->_scopeConfig->getValue(
                'design/footer/copyright',
                \Magento\Store\Model\ScopeInterface::SCOPE_STORE
            );
        }
        return $this->replaceCurrentYear((string)__($this->_copyright));
    }

    /**
     * Retrieve Miscellaneous HTML information
     *
     * @return string
     * @since 100.1.0
     */
    public function getMiscellaneousHtml()
    {
        if ($this->miscellaneousHtml === null) {
            $this->miscellaneousHtml = $this->_scopeConfig->getValue(
                'design/footer/absolute_footer',
                \Magento\Store\Model\ScopeInterface::SCOPE_STORE
            );
        }
        return $this->miscellaneousHtml;
    }

    /**
     * Return identifiers for produced content
     *
     * @return array
     */
    public function getIdentities()
    {
        return [\Magento\Store\Model\Store::CACHE_TAG, self::CMS_BLOCK_CACHE_TAG];
    }

    /**
     * Get block cache life time
     *
     * @return int
     * @since 100.2.4
     */
    protected function getCacheLifetime()
    {
        return parent::getCacheLifetime() ?: 3600;
    }

    /**
     * Replace YYYY with the current year
     *
     * @param string $text
     */
    private function replaceCurrentYear(string $text): string
    {
        return str_replace('{YYYY}', (new \DateTime())->format('Y'), $text);
    }
}
