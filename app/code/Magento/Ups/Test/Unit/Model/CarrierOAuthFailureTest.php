<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Ups\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\AsyncClientInterface;
use Magento\Framework\Phrase;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Quote\Model\Quote\Address\RateResult\Error;
use Magento\Quote\Model\Quote\Address\RateResult\ErrorFactory;
use Magento\Shipping\Model\Rate\Result;
use Magento\Shipping\Model\Rate\Result\ProxyDeferredFactory;
use Magento\Shipping\Model\Rate\ResultFactory;
use Magento\Ups\Model\Carrier;
use Magento\Ups\Model\UpsAuth;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Verify that UPS OAuth failures do not escape rate collection.
 */
class CarrierOAuthFailureTest extends TestCase
{
    public function testCollectRatesReturnsCarrierErrorWhenAuthenticationFails(): void
    {
        $helper = new ObjectManager($this);
        $carrierErrorMessage = 'UPS rates are temporarily unavailable.';
        $exception = new LocalizedException(new Phrase('cURL error 28: OAuth connection timed out'));
        $auth = $this->createMock(UpsAuth::class);
        $auth->expects($this->once())->method('getAccessToken')->willThrowException($exception);
        $httpClient = $this->createMock(AsyncClientInterface::class);
        $httpClient->expects($this->never())->method('request');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('critical')->with($this->identicalTo($exception));

        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $path): bool => $path === 'carriers/ups/active'
        );
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path) => [
                'carriers/ups/type' => 'UPS_REST',
                'carriers/ups/title' => 'UPS',
                'carriers/ups/specificerrmsg' => $carrierErrorMessage,
                'carriers/ups/username' => 'user',
                'carriers/ups/password' => 'password',
            ][$path] ?? null
        );
        $errorFactory = $this->createMock(ErrorFactory::class);
        $errorFactory->method('create')->willReturn(new Error());
        $rateFactory = $this->createMock(ResultFactory::class);
        $rateFactory->method('create')->willReturn($helper->getObject(Result::class));
        $proxyFactory = $this->createMock(ProxyDeferredFactory::class);
        $proxyFactory->expects($this->once())->method('create')->willReturnCallback(
            static fn (array $arguments): Result => $arguments['deferred']->get()
        );

        $carrier = $this->getMockBuilder(Carrier::class)
            ->onlyMethods(['setRequest'])
            ->setConstructorArgs(array_values($helper->getConstructArguments(Carrier::class, [
                'scopeConfig' => $scopeConfig,
                'rateErrorFactory' => $errorFactory,
                'logger' => $logger,
                'rateFactory' => $rateFactory,
                'upsAuth' => $auth,
                'asyncHttpClient' => $httpClient,
                'proxyDeferredFactory' => $proxyFactory,
            ])))
            ->getMock();
        $request = new RateRequest();
        $carrier->expects($this->once())->method('setRequest')->with($request)->willReturnSelf();

        $result = $carrier->collectRates($request);

        $this->assertInstanceOf(Result::class, $result);
        $this->assertTrue($result->getError());
        $rates = $result->getAllRates();
        $this->assertCount(1, $rates);
        $this->assertInstanceOf(Error::class, $rates[0]);
        $this->assertSame('ups', $rates[0]->getCarrier());
        $this->assertSame($carrierErrorMessage, $rates[0]->getErrorMessage());
        $this->assertNotSame($exception->getMessage(), $rates[0]->getErrorMessage());
    }
}
