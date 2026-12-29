<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Directory\Model\Currency\Import;

use Magento\Directory\Model\CurrencyFactory;
use Magento\Framework\HTTP\Client\CurlFactory;
use Psr\Log\LoggerInterface;

/**
 * Currency rate import from the European Central Bank daily reference rates.
 *
 * Public data, no account and no API key. The ECB quotes about 30 currencies against EUR once per
 * working day (around 16:00 CET); every pair is computed through EUR, so any quoted base currency works.
 *
 * A target currency the ECB does not quote is skipped: its rate is left out of the result, so both the
 * manual and the scheduled import keep its last saved rate and still update the others. It is logged,
 * not added to the messages, because any message makes the scheduled import discard every rate.
 * An unquoted base currency, a failed download or an unreadable answer are still reported.
 *
 * @see https://www.ecb.europa.eu/stats/policy_and_exchange_rates/euro_reference_exchange_rates/html/index.en.html
 */
class Ecb extends AbstractImport
{
    public const URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';

    /**
     * Irrevocable conversion rates (units per 1 EUR) of currencies replaced by the euro, which the ECB no
     * longer quotes while stores may still display prices in them.
     */
    public const FIXED_EUR_RATES = [
        'BGN' => 1.95583, // Bulgaria, 1 January 2026
        'HRK' => 7.53450, // Croatia, 1 January 2023
    ];

    private const TIMEOUT = 20;

    /**
     * Units of each currency per 1 EUR; an empty array once the download failed
     *
     * @var array<string, float>|null
     */
    private ?array $rates = null;

    /**
     * Target currencies already logged as unquoted in this run
     *
     * @var array<string, true>
     */
    private array $skipped = [];

    /**
     * @param CurrencyFactory $currencyFactory
     * @param CurlFactory $curlFactory
     * @param LoggerInterface $logger
     */
    public function __construct(
        CurrencyFactory $currencyFactory,
        private readonly CurlFactory $curlFactory,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($currencyFactory);
    }

    /**
     * Fetch all rates with a single download.
     *
     * Overridden so that one request serves every pair, and without the set_time_limit()/ini_restore()
     * calls of the parent, which are not needed for one short request.
     *
     * @return array<string, array<string, float|null>>
     */
    public function fetchRates()
    {
        $data = [];
        $currencies = $this->_getCurrencyCodes();
        foreach ($this->_getDefaultCurrencyCodes() as $currencyFrom) {
            $data[$currencyFrom] = [];
            foreach ($currencies as $currencyTo) {
                $data[$currencyFrom][$currencyTo] = $currencyFrom === $currencyTo
                    ? 1.0
                    : $this->_convert($currencyFrom, $currencyTo);
            }
            ksort($data[$currencyFrom]);
        }

        return $data;
    }

    /**
     * Rate from one currency to another through EUR; null when the ECB does not quote one of them.
     *
     * An unquoted base currency is reported, since no rate can be imported for it at all. An unquoted
     * target currency is only logged, so that it is skipped instead of stopping the scheduled import.
     *
     * @param string $currencyFrom
     * @param string $currencyTo
     * @return float|null
     */
    protected function _convert($currencyFrom, $currencyTo)
    {
        $rates = $this->getRates();
        if (!$rates) {
            return null;
        }
        if (!isset($rates[$currencyFrom])) {
            $this->_messages[] = __('We can\'t retrieve a rate from %1 for %2.', self::URL, $currencyFrom);
            return null;
        }
        if (!isset($rates[$currencyTo])) {
            if (!isset($this->skipped[$currencyTo])) {
                $this->skipped[$currencyTo] = true;
                $this->logger->warning(
                    sprintf('The ECB does not quote %s; its currency rates are left unchanged.', $currencyTo)
                );
            }
            return null;
        }

        return round($rates[$currencyTo] / $rates[$currencyFrom], 12);
    }

    /**
     * Units of each currency per 1 EUR, downloaded once per import run.
     *
     * @return array<string, float>
     */
    private function getRates(): array
    {
        if ($this->rates !== null) {
            return $this->rates;
        }
        $this->rates = [];
        try {
            $curl = $this->curlFactory->create();
            $curl->setTimeout(self::TIMEOUT);
            $curl->get(self::URL);
            if ($curl->getStatus() !== 200) {
                throw new \UnexpectedValueException('HTTP ' . $curl->getStatus());
            }
            $this->rates = $this->parse((string)$curl->getBody());
        } catch (\Exception $e) {
            $this->_messages[] = __('We can\'t retrieve rates from %1: %2', self::URL, $e->getMessage());
        }

        return $this->rates;
    }

    /**
     * Read the ECB daily document into units of each currency per 1 EUR, EUR itself included.
     *
     * @param string $xml
     * @return array<string, float>
     * @throws \UnexpectedValueException
     */
    private function parse(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $document = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if ($document === false) {
            throw new \UnexpectedValueException('The answer is not XML.');
        }

        $rates = ['EUR' => 1.0];
        // Cube/Cube[@time]/Cube[@currency][@rate]; the envelope namespaces are not needed for that
        foreach ($document->xpath('//*[local-name()="Cube"][@currency][@rate]') ?: [] as $cube) {
            $code = strtoupper((string)$cube['currency']);
            $rate = (float)(string)$cube['rate'];
            if (preg_match('/^[A-Z]{3}$/', $code) && $rate > 0) {
                $rates[$code] = $rate;
            }
        }
        if (count($rates) < 2) {
            throw new \UnexpectedValueException('The answer carries no rates.');
        }
        foreach (self::FIXED_EUR_RATES as $code => $rate) {
            $rates[$code] ??= $rate;
        }

        return $rates;
    }
}
