<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Customer\Test\Unit\Block\Form\Login;

use Magento\Customer\Block\Form\Login\RegistrationInfo;
use Magento\Customer\Model\Registration;
use Magento\Customer\Model\Url;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;

/**
 * Account creation without a checkout session.
 */
class RegistrationInfoTest extends TestCase
{
    public function testRegistrationLink(): void
    {
        $url = $this->createMock(Url::class);
        $url->expects(self::once())->method('getRegisterUrl')->willReturn('/register');
        $registration = $this->createStub(Registration::class);
        $block = (new ObjectManager($this))->getObject(RegistrationInfo::class, [
            'customerUrl' => $url,
            'registration' => $registration,
        ]);
        self::assertSame($registration, $block->getRegistration());
        self::assertSame('/register', $block->getCreateAccountUrl());
        $block->setData('create_account_url', '/custom');
        self::assertSame('/custom', $block->getCreateAccountUrl());
    }
}
