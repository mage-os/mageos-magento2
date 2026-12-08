<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Directory\Test\Unit\Model\Currency\Import;

use Magento\Directory\Model\Currency;
use Magento\Directory\Model\Currency\Import\Ecb;
use Magento\Directory\Model\CurrencyFactory;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\HTTP\Client\CurlFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class EcbTest extends TestCase
{
    private const DOCUMENT = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<gesmes:Envelope xmlns:gesmes="http://www.gesmes.org/xml/2002-08-01"
                 xmlns="http://www.ecb.int/vocabulary/2002-08-01/eurofxref">
    <gesmes:subject>Reference rates</gesmes:subject>
    <gesmes:Sender>
        <gesmes:name>European Central Bank</gesmes:name>
    </gesmes:Sender>
    <Cube>
        <Cube time='2026-11-26'>
            <Cube currency='USD' rate='1.0975'/>
            <Cube currency='PLN' rate='4.2810'/>
            <Cube currency='RON' rate='5.3440'/>
        </Cube>
    </Cube>
</gesmes:Envelope>
XML;

    /**
     * @var Curl|MockObject|Stub|null
     */
    private $curl;

    /**
     * @var LoggerInterface|MockObject|Stub|null
     */
    private $logger;

    public function testCrossRatesGoThroughEurWithOneDownload(): void
    {
        $this->curl = $this->createMock(Curl::class);
        $this->answer(200, self::DOCUMENT);
        $this->curl->expects($this->once())->method('setTimeout')->with(20);
        $this->curl->expects($this->once())->method('get')->with(Ecb::URL);

        $rates = $this->service(['RON', 'EUR', 'USD'], ['EUR', 'RON', 'USD'])->fetchRates();

        $this->assertSame(1.0, $rates['RON']['RON']);
        $this->assertSame(5.344, $rates['EUR']['RON']);
        $this->assertSame(round(1 / 5.344, 12), $rates['RON']['EUR']);
        $this->assertSame(round(1.0975 / 5.344, 12), $rates['RON']['USD']);
        $this->assertSame(round(5.344 / 1.0975, 12), $rates['USD']['RON']);
    }

    public function testReplacedCurrenciesUseTheIrrevocableRateWhenNotQuoted(): void
    {
        $this->answer(200, self::DOCUMENT);

        $rates = $this->service(['EUR', 'RON'], ['EUR', 'BGN', 'HRK'])->fetchRates();

        $this->assertSame(1.95583, $rates['EUR']['BGN']);
        $this->assertSame(round(1.95583 / 5.344, 12), $rates['RON']['BGN']);
        $this->assertSame(7.5345, $rates['EUR']['HRK']);
        $this->assertSame(round(7.5345 / 5.344, 12), $rates['RON']['HRK']);
    }

    public function testAQuotedBgnIsKept(): void
    {
        $this->answer(
            200,
            '<Envelope><Cube><Cube time="2025-12-30"><Cube currency="BGN" rate="1.9558"/></Cube></Cube></Envelope>'
        );

        $rates = $this->service(['EUR'], ['EUR', 'BGN'])->fetchRates();

        $this->assertSame(1.9558, $rates['EUR']['BGN']);
    }

    public function testAnUnquotedTargetCurrencyIsSkippedAndLoggedOnce(): void
    {
        $this->answer(200, self::DOCUMENT);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->logger->expects($this->once())->method('warning')->with($this->stringContains('XYZ'));
        $service = $this->service(['EUR', 'RON'], ['EUR', 'RON', 'XYZ']);

        $rates = $service->fetchRates();

        $this->assertSame(5.344, $rates['EUR']['RON']);
        $this->assertNull($rates['EUR']['XYZ']);
        $this->assertNull($rates['RON']['XYZ']);
        // No message: any message makes the scheduled import discard every rate, the quoted ones included
        $this->assertSame([], $service->getMessages());
    }

    public function testAnUnquotedBaseCurrencyIsReported(): void
    {
        $this->answer(200, self::DOCUMENT);
        $service = $this->service(['XYZ'], ['EUR', 'XYZ']);

        $rates = $service->fetchRates();

        $this->assertNull($rates['XYZ']['EUR']);
        $this->assertSame(1.0, $rates['XYZ']['XYZ']);
        $this->assertCount(1, $service->getMessages());
        $this->assertStringContainsString('XYZ', (string)$service->getMessages()[0]);
    }

    public function testAFailedDownloadYieldsNoRatesAndOneMessage(): void
    {
        $this->answer(503, 'Service unavailable');
        $service = $this->service(['RON', 'EUR'], ['EUR', 'RON', 'USD']);

        $rates = $service->fetchRates();

        $this->assertNull($rates['RON']['EUR']);
        $this->assertNull($rates['EUR']['USD']);
        $this->assertSame(1.0, $rates['EUR']['EUR']);
        $this->assertCount(1, $service->getMessages());
        $this->assertStringContainsString('HTTP 503', (string)$service->getMessages()[0]);
    }

    public function testAnAnswerThatIsNotXmlIsReported(): void
    {
        $this->answer(200, '<html><body>Maintenance');
        $service = $this->service(['EUR'], ['EUR', 'USD']);

        $rates = $service->fetchRates();

        $this->assertNull($rates['EUR']['USD']);
        $this->assertCount(1, $service->getMessages());
        $this->assertStringContainsString('not XML', (string)$service->getMessages()[0]);
    }

    public function testXmlWithoutRatesIsReported(): void
    {
        $this->answer(200, '<Envelope><Cube><Cube time="2026-11-26"/></Cube></Envelope>');
        $service = $this->service(['EUR'], ['EUR', 'USD']);

        $rates = $service->fetchRates();

        $this->assertNull($rates['EUR']['USD']);
        $this->assertStringContainsString('no rates', (string)$service->getMessages()[0]);
    }

    /**
     * @param string[] $base
     * @param string[] $allowed
     * @return Ecb
     */
    private function service(array $base, array $allowed): Ecb
    {
        $currency = $this->createStub(Currency::class);
        $currency->method('getConfigBaseCurrencies')->willReturn($base);
        $currency->method('getConfigAllowCurrencies')->willReturn($allowed);
        $currencyFactory = $this->createStub(CurrencyFactory::class);
        $currencyFactory->method('create')->willReturn($currency);
        $curlFactory = $this->createStub(CurlFactory::class);
        $curlFactory->method('create')->willReturn($this->curl);

        return new Ecb($currencyFactory, $curlFactory, $this->logger ?? $this->createStub(LoggerInterface::class));
    }

    private function answer(int $status, string $body): void
    {
        $this->curl ??= $this->createStub(Curl::class);
        $this->curl->method('getStatus')->willReturn($status);
        $this->curl->method('getBody')->willReturn($body);
    }
}
