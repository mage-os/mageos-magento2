<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Customer\Block\Form\Login;

use Magento\Customer\Model\Registration;
use Magento\Customer\Model\Url;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

/**
 * Link to account registration when checkout is not installed.
 */
class RegistrationInfo extends Template
{
    /**
     * @var Url
     */
    protected $_customerUrl;

    /**
     * @var Registration
     */
    protected $registration;

    /**
     * @param Context $context
     * @param Registration $registration
     * @param Url $customerUrl
     * @param array $data
     */
    public function __construct(Context $context, Registration $registration, Url $customerUrl, array $data = [])
    {
        parent::__construct($context, $data);
        $this->registration = $registration;
        $this->_customerUrl = $customerUrl;
    }

    /**
     * Return registration settings.
     *
     * @return Registration
     */
    public function getRegistration()
    {
        return $this->registration;
    }

    /**
     * Retrieve the configured account creation URL.
     *
     * @return string
     */
    public function getCreateAccountUrl()
    {
        return $this->getData('create_account_url') ?? $this->_customerUrl->getRegisterUrl();
    }
}
