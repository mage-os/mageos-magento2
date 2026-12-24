<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CustomerGraphQl\Test\Unit\Model\Context;

use Magento\Authorization\Model\CompositeUserContext;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Config\Share;
use Magento\Customer\Model\ResourceModel\CustomerRepository;
use Magento\Customer\Model\Session;
use Magento\CustomerGraphQl\Model\Authorization\CustomerSessionUserContext;
use Magento\CustomerGraphQl\Model\Context\AddUserInfoToContext;
use Magento\Framework\App\Request\Http;
use Magento\Framework\ObjectManager\Helper\Composite;
use Magento\GraphQl\Model\Query\ContextParameters;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Webapi\Model\Authorization\GuestUserContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Customer data must respect the resolved GraphQL context during response cleanup.
 */
class AddUserInfoToContextScopeTest extends TestCase
{
    /**
     * @param bool $isGet
     * @param bool $useSession
     * @param int $websiteId
     * @return void
     */
    #[DataProvider('identityProvider')]
    public function testCustomerDataRespectsEffectiveWebsite(bool $isGet, bool $useSession, int $websiteId): void
    {
        $session = $this->createMock(Session::class);
        $session->expects($this->never())->method('isLoggedIn');
        $session->expects($this->never())->method('getCustomerData');
        $request = $this->createMock(Http::class);
        $request->method('isGet')->willReturn($isGet);
        $request->method('getHeader')->with('Store')->willReturn(' other ');
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getWebsiteId')->willReturn(1);
        $customer->method('getGroupId')->willReturn(3);
        $repository = $this->createMock(CustomerRepository::class);
        $repository->method('getById')->with(7)->willReturn($customer);
        $share = $this->createMock(Share::class);
        $share->method('isWebsiteScope')->willReturn(true);
        $store = $this->createMock(Store::class);
        $store->method('getWebsiteId')->willReturn($websiteId);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->expects($this->once())->method('getStore')->with('other')->willReturn($store);

        if ($useSession) {
            $session->expects($this->once())->method('getId')->willReturn(7);
            $userContext = new CustomerSessionUserContext($session, $request);
        } else {
            $userContext = $this->createMock(UserContextInterface::class);
            $userContext->method('getUserId')->willReturn(7);
            $userContext->method('getUserType')->willReturn(UserContextInterface::USER_TYPE_CUSTOMER);
        }

        $isCustomer = $websiteId === 1;
        $session->expects($isCustomer ? $this->once() : $this->never())->method('setCustomerData')->with($customer);
        $session->expects($isCustomer ? $this->once() : $this->never())->method('setCustomerGroupId')->with(3);
        $processor = new AddUserInfoToContext($userContext, $session, $repository, $share, $storeManager, $request);
        $parameters = new ContextParameters();
        $processor->execute($parameters);

        $this->assertSame($isCustomer ? 7 : 0, $parameters->getUserId());
        $this->assertSame($isCustomer, $parameters->getExtensionAttributesData()['is_customer']);
        $this->assertSame($isCustomer ? $customer : null, $processor->getLoggedInCustomerData());
    }

    /**
     * @return array
     */
    public static function identityProvider(): array
    {
        return [
            'token GET rejected' => [true, false, 2],
            'token POST rejected' => [false, false, 2],
            'session POST rejected' => [false, true, 2],
            'token GET accepted' => [true, false, 1],
            'token POST accepted' => [false, false, 1],
            'session POST accepted' => [false, true, 1],
        ];
    }

    /**
     * @return void
     */
    public function testSessionOnlyGetRemainsGuestAndResetRestoresUnresolvedState(): void
    {
        $session = $this->createMock(Session::class);
        $session->expects($this->never())->method('getId');
        $session->expects($this->once())->method('isLoggedIn')->willReturn(true);
        $customer = $this->createMock(CustomerInterface::class);
        $session->expects($this->once())->method('getCustomerData')->willReturn($customer);
        $request = $this->createMock(Http::class);
        $request->method('isGet')->willReturn(true);
        $repository = $this->createMock(CustomerRepository::class);
        $repository->expects($this->never())->method('getById');
        $share = $this->createMock(Share::class);
        $share->expects($this->never())->method('isWebsiteScope');
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $userContext = new CompositeUserContext(new Composite(), [
            ['type' => new CustomerSessionUserContext($session, $request), 'sortOrder' => 20],
            ['type' => new GuestUserContext(), 'sortOrder' => 100],
        ]);
        $processor = new AddUserInfoToContext($userContext, $session, $repository, $share, $storeManager, $request);
        $parameters = new ContextParameters();
        $processor->execute($parameters);

        $this->assertSame(0, $parameters->getUserId());
        $this->assertFalse($parameters->getExtensionAttributesData()['is_customer']);
        $this->assertNull($processor->getLoggedInCustomerData());
        $processor->_resetState();
        $this->assertSame($customer, $processor->getLoggedInCustomerData());
    }
}
