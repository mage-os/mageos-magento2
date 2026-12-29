<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Customer\Controller\Account;

use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Xpath;
use Magento\TestFramework\TestCase\AbstractController;

/**
 * The login page renders one login form: its own, not also the authentication popup's.
 */
#[AppArea('frontend')]
class LoginTest extends AbstractController
{
    /**
     * Marker of the authentication popup block, from Magento_Customer::account/authentication-popup.phtml.
     */
    private const POPUP_XPATH = "//div[@id='authenticationPopup']";

    /**
     * The popup adds a second login form, with the same id="login-form" and a second password field.
     *
     * @return void
     */
    public function testLoginPageHasNoAuthenticationPopup(): void
    {
        $this->dispatch('customer/account/login');
        $html = $this->getResponse()->getBody();

        $this->assertEquals(
            1,
            Xpath::getElementsCountForXpath("//form[@id='login-form']", $html),
            'The login page must render its login form'
        );
        $this->assertEquals(
            0,
            Xpath::getElementsCountForXpath(self::POPUP_XPATH, $html),
            'The login page must not render the authentication popup'
        );
    }

    /**
     * Other pages keep the popup: the mini cart opens it when guests may not check out.
     *
     * @return void
     */
    public function testOtherPagesKeepAuthenticationPopup(): void
    {
        $this->dispatch('customer/account/create');

        $this->assertEquals(
            1,
            Xpath::getElementsCountForXpath(self::POPUP_XPATH, $this->getResponse()->getBody()),
            'The authentication popup must stay on pages other than the login page'
        );
    }
}
