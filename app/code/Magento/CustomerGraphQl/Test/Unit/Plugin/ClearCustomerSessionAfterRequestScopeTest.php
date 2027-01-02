<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CustomerGraphQl\Test\Unit\Plugin;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Config\Share;
use Magento\Customer\Model\ResourceModel\CustomerRepository;
use Magento\Customer\Model\Session;
use Magento\CustomerGraphQl\Model\Authorization\CustomerSessionUserContext;
use Magento\CustomerGraphQl\Model\Context\AddUserInfoToContext;
use Magento\CustomerGraphQl\Plugin\ClearCustomerSessionAfterRequest;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResponseInterface;
use Magento\GraphQl\Controller\GraphQl;
use Magento\GraphQl\Model\Query\ContextParameters;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Webapi\Model\Authorization\TokenUserContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Rejected GraphQL customer identities must preserve the storefront session.
 */
class ClearCustomerSessionAfterRequestScopeTest extends TestCase
{
    /**
     * @param bool $useSession
     * @param bool $isGet
     * @return void
     */
    #[DataProvider('identityProvider')]
    public function testRejectedCustomerLeavesSessionUntouched(bool $useSession, bool $isGet): void
    {
        $session = $this->createMock(Session::class);
        $session->expects($this->never())->method('setCustomerId');
        $session->expects($this->never())->method('setCustomerGroupId');
        $session->expects($this->never())->method('setCustomerData');
        $session->expects($this->never())->method('isLoggedIn');
        $session->expects($this->never())->method('getCustomerData');
        $request = $this->createMock(Http::class);
        $request->method('isGet')->willReturn($isGet);
        $request->method('getHeader')->with('Store')->willReturn('other');

        if ($useSession) {
            $session->method('getId')->willReturn(7);
            $userContext = new CustomerSessionUserContext($session, $request);
        } else {
            $session->expects($this->never())->method('getId');
            $userContext = $this->createMock(TokenUserContext::class);
            $userContext->method('getUserId')->willReturn(7);
            $userContext->method('getUserType')->willReturn(UserContextInterface::USER_TYPE_CUSTOMER);
        }

        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getWebsiteId')->willReturn(1);
        $repository = $this->createMock(CustomerRepository::class);
        $repository->expects($this->once())->method('getById')->with(7)->willReturn($customer);
        $share = $this->createMock(Share::class);
        $share->method('isWebsiteScope')->willReturn(true);
        $store = $this->createMock(Store::class);
        $store->method('getWebsiteId')->willReturn(2);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->expects($this->once())->method('getStore')->with('other')->willReturn($store);
        $processor = new AddUserInfoToContext($userContext, $session, $repository, $share, $storeManager, $request);
        $parameters = new ContextParameters();
        $processor->execute($parameters);

        $this->assertSame(0, $parameters->getUserId());
        $this->assertFalse($parameters->getExtensionAttributesData()['is_customer']);
        $this->assertNull($processor->getLoggedInCustomerData());

        $plugin = new ClearCustomerSessionAfterRequest($userContext, $session, $repository, $processor);
        $response = $this->createMock(ResponseInterface::class);
        $this->assertSame($response, $plugin->afterDispatch($this->createMock(GraphQl::class), $response));
        $this->assertNull($processor->getLoggedInCustomerData());
    }

    /**
     * @return array
     */
    public static function identityProvider(): array
    {
        return [
            'session POST' => [true, false],
            'bearer token GET' => [false, true],
            'bearer token POST' => [false, false],
        ];
    }
}
