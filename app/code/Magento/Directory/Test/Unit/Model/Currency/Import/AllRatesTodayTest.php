<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Directory\Test\Unit\Model\Currency\Import;

use Magento\Directory\Model\Currency;
use Magento\Directory\Model\Currency\Import\AllRatesToday;
use Magento\Directory\Model\CurrencyFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\HTTP\LaminasClient;
use Magento\Framework\HTTP\LaminasClientFactory;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager as ObjectManagerHelper;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * AllRatesToday currency import test.
 */
class AllRatesTodayTest extends TestCase
{
    use MockCreationTrait;

    /**
     * @var AllRatesToday
     */
    private $model;

    /**
     * @var CurrencyFactory|MockObject
     */
    private $currencyFactory;

    /**
     * @var LaminasClientFactory|MockObject
     */
    private $httpClientFactory;

    /**
     * @var ScopeConfigInterface|Stub
     */
    private $scopeConfig;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->currencyFactory = $this->getMockBuilder(CurrencyFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['create'])
            ->getMock();
        $this->httpClientFactory = $this->getMockBuilder(LaminasClientFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['create'])
            ->getMock();
        $this->scopeConfig = $this->createStub(ScopeConfigInterface::class);

        $objectManagerHelper = new ObjectManagerHelper($this);
        $this->model = $objectManagerHelper->getObject(
            AllRatesToday::class,
            [
                'currencyFactory' => $this->currencyFactory,
                'scopeConfig' => $this->scopeConfig,
                'httpClientFactory' => $this->httpClientFactory,
            ]
        );
    }

    /**
     * Prepare CurrencyFactory mock.
     */
    private function prepareCurrencyFactoryMock(): void
    {
        /** @var Currency|MockObject $currency */
        $currency = $this->getMockBuilder(Currency::class)
            ->disableOriginalConstructor()
            ->getMock();
        $currency->expects($this->once())->method('getConfigBaseCurrencies')->willReturn(['USD']);
        $currency->expects($this->once())->method('getConfigAllowCurrencies')->willReturn(['EUR', 'UAH', 'USD']);

        $this->currencyFactory->expects($this->atLeastOnce())->method('create')->willReturn($currency);
    }

    /**
     * Prepare scope config mock.
     *
     * @param string $apiKey
     */
    private function prepareScopeConfigMock(string $apiKey): void
    {
        $this->scopeConfig->method('getValue')
            ->willReturnCallback(
                function ($path, $scope) use ($apiKey) {
                    if ($path === 'currency/allratestoday/api_key' && $scope === 'store') {
                        return $apiKey;
                    }
                    if ($path === 'currency/allratestoday/timeout' && $scope === 'store') {
                        return 100;
                    }
                    return null;
                }
            );
    }

    /**
     * Prepare FetchRates test.
     *
     * @param string $responseBody
     */
    private function prepareFetchRatesTest(string $responseBody): void
    {
        $this->prepareCurrencyFactoryMock();
        $this->prepareScopeConfigMock('api_key');

        /** @var LaminasClient|MockObject $httpClient */
        $httpClient = $this->getMockBuilder(LaminasClient::class)
            ->disableOriginalConstructor()
            ->getMock();
        /** @var DataObject|MockObject $httpResponse */
        $httpResponse = $this->createPartialMockWithReflection(
            DataObject::class,
            ['getBody']
        );

        $this->httpClientFactory->expects($this->once())->method('create')->willReturn($httpClient);
        $httpClient->expects($this->once())
            ->method('setUri')
            ->with('https://allratestoday.com/api/v1/rates?source=USD&target=EUR,UAH,USD')
            ->willReturnSelf();
        $httpClient->expects($this->once())->method('setOptions')->willReturnSelf();
        $httpClient->expects($this->once())
            ->method('setHeaders')
            ->with(['Authorization' => 'Bearer api_key', 'Accept' => 'application/json'])
            ->willReturnSelf();
        $httpClient->expects($this->once())->method('setMethod')->willReturnSelf();
        $httpClient->expects($this->once())->method('send')->willReturn($httpResponse);
        $httpResponse->expects($this->once())->method('getBody')->willReturn($responseBody);
    }

    /**
     * Test Fetch Rates
     */
    public function testFetchRates(): void
    {
        $responseBody = '[{"rate":0.891285,"source":"USD","target":"EUR","time":"2026-12-06T12:00:00Z"},'
            . '{"rate":41.52,"source":"USD","target":"UAH","time":"2026-12-06T12:00:00Z"}]';
        $this->prepareFetchRatesTest($responseBody);

        self::assertEquals(
            ['USD' => ['EUR' => 0.891285, 'UAH' => 41.52, 'USD' => 1]],
            $this->model->fetchRates()
        );
        self::assertEmpty($this->model->getMessages());
    }

    /**
     * Test FetchRates when a currency is missing from the response.
     */
    public function testFetchRatesWhenCurrencyIsMissing(): void
    {
        $responseBody = '[{"rate":0.891285,"source":"USD","target":"EUR","time":"2026-12-06T12:00:00Z"}]';
        $this->prepareFetchRatesTest($responseBody);

        self::assertEquals(
            ['USD' => ['EUR' => 0.891285, 'UAH' => null, 'USD' => 1]],
            $this->model->fetchRates()
        );
        $messages = $this->model->getMessages();
        self::assertCount(1, $messages);
        self::assertEquals(
            "We can't retrieve a rate from https://allratestoday.com for UAH.",
            (string)$messages[0]
        );
    }

    /**
     * Test FetchRates when Service Response is empty.
     */
    public function testFetchRatesWhenServiceResponseIsEmpty(): void
    {
        $this->prepareFetchRatesTest('');

        self::assertEquals(['USD' => ['EUR' => null, 'UAH' => null, 'USD' => 1]], $this->model->fetchRates());
        self::assertCount(2, $this->model->getMessages());
    }

    /**
     * Test FetchRates when Service Response has error.
     */
    public function testFetchRatesWhenServiceResponseHasError(): void
    {
        $this->prepareFetchRatesTest('{"error":"Invalid API key"}');

        self::assertEquals(['USD' => ['EUR' => null, 'UAH' => null, 'USD' => null]], $this->model->fetchRates());
        $messages = $this->model->getMessages();
        self::assertEquals('Invalid API key', (string)$messages[0]);
    }

    /**
     * Test FetchRates when no API key is configured.
     */
    public function testFetchRatesWithoutApiKey(): void
    {
        $this->prepareCurrencyFactoryMock();
        $this->prepareScopeConfigMock('');
        $this->httpClientFactory->expects($this->never())->method('create');

        self::assertEquals(['USD' => ['EUR' => null, 'UAH' => null, 'USD' => null]], $this->model->fetchRates());
        $messages = $this->model->getMessages();
        self::assertEquals(
            'No API Key was specified or an invalid API Key was specified.',
            (string)$messages[0]
        );
    }
}
