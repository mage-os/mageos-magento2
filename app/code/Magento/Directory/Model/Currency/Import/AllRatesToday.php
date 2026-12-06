<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Directory\Model\Currency\Import;

use Exception;
use Laminas\Http\Request;
use Magento\Directory\Model\CurrencyFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\HTTP\LaminasClient;
use Magento\Framework\HTTP\LaminasClientFactory;
use Magento\Store\Model\ScopeInterface;

/**
 * Currency rate import model (https://allratestoday.com)
 */
class AllRatesToday extends AbstractImport
{
    public const SERVICE_HOST = 'https://allratestoday.com';

    private const SERVICE_URL_PATH = '/api/v1/rates?source={{CURRENCY_FROM}}&target={{CURRENCY_TO}}';

    /**
     * @var LaminasClientFactory
     */
    private $httpClientFactory;

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @param CurrencyFactory $currencyFactory
     * @param ScopeConfigInterface $scopeConfig
     * @param LaminasClientFactory $httpClientFactory
     */
    public function __construct(
        CurrencyFactory $currencyFactory,
        ScopeConfigInterface $scopeConfig,
        LaminasClientFactory $httpClientFactory
    ) {
        parent::__construct($currencyFactory);
        $this->scopeConfig = $scopeConfig;
        $this->httpClientFactory = $httpClientFactory;
    }

    /**
     * @inheritdoc
     */
    public function fetchRates()
    {
        $data = [];
        $currencies = $this->_getCurrencyCodes();
        $defaultCurrencies = $this->_getDefaultCurrencyCodes();

        foreach ($defaultCurrencies as $currencyFrom) {
            if (!isset($data[$currencyFrom])) {
                $data[$currencyFrom] = [];
            }
            $data = $this->convertBatch($data, $currencyFrom, $currencies);
            ksort($data[$currencyFrom]);
        }
        return $data;
    }

    /**
     * Return currencies convert rates in batch mode
     *
     * @param array $data
     * @param string $currencyFrom
     * @param array $currenciesTo
     * @return array
     */
    private function convertBatch(array $data, string $currencyFrom, array $currenciesTo): array
    {
        $apiKey = (string)$this->scopeConfig->getValue(
            'currency/allratestoday/api_key',
            ScopeInterface::SCOPE_STORE
        );
        if ($apiKey === '') {
            $this->_messages[] = __('No API Key was specified or an invalid API Key was specified.');
            $data[$currencyFrom] = $this->makeEmptyResponse($currenciesTo);
            return $data;
        }

        $url = str_replace(
            ['{{CURRENCY_FROM}}', '{{CURRENCY_TO}}'],
            [$currencyFrom, implode(',', $currenciesTo)],
            self::SERVICE_HOST . self::SERVICE_URL_PATH
        );
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        set_time_limit(0);
        try {
            $response = $this->getServiceResponse($url, $apiKey);
        } finally {
            ini_restore('max_execution_time');
        }

        if (!$this->validateResponse($response)) {
            $data[$currencyFrom] = $this->makeEmptyResponse($currenciesTo);
            return $data;
        }

        $rates = [];
        foreach ($response as $entry) {
            if (is_array($entry)
                && isset($entry['source'], $entry['target'], $entry['rate'])
                && $entry['source'] === $currencyFrom
                && is_numeric($entry['rate'])
            ) {
                $rates[$entry['target']] = (float)$entry['rate'];
            }
        }

        foreach ($currenciesTo as $currencyTo) {
            if ($currencyFrom === $currencyTo) {
                $data[$currencyFrom][$currencyTo] = $this->_numberFormat(1);
            } elseif (empty($rates[$currencyTo])) {
                $this->_messages[] = __('We can\'t retrieve a rate from %1 for %2.', self::SERVICE_HOST, $currencyTo);
                $data[$currencyFrom][$currencyTo] = null;
            } else {
                $data[$currencyFrom][$currencyTo] = $this->_numberFormat($rates[$currencyTo]);
            }
        }

        return $data;
    }

    /**
     * Get service response
     *
     * @param string $url
     * @param string $apiKey
     * @param int $retry
     * @return array
     */
    private function getServiceResponse(string $url, string $apiKey, int $retry = 0): array
    {
        /** @var LaminasClient $httpClient */
        $httpClient = $this->httpClientFactory->create();
        $response = [];

        try {
            $httpClient->setUri($url);
            $httpClient->setOptions(
                [
                    'timeout' => $this->scopeConfig->getValue(
                        'currency/allratestoday/timeout',
                        ScopeInterface::SCOPE_STORE
                    ),
                ]
            );
            $httpClient->setHeaders(
                [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Accept' => 'application/json',
                ]
            );
            $httpClient->setMethod(Request::METHOD_GET);
            $jsonResponse = $httpClient->send()->getBody();

            $response = json_decode((string)$jsonResponse, true);
            $response = is_array($response) ? $response : [];
        } catch (Exception $e) {
            if ($retry == 0) {
                $response = $this->getServiceResponse($url, $apiKey, 1);
            }
        }
        return $response;
    }

    /**
     * Validate rates response.
     *
     * A successful response is a list of rate entries; an error is an object with an "error" field.
     *
     * @param array $response
     * @return bool
     */
    private function validateResponse(array $response): bool
    {
        if (!isset($response['error'])) {
            return true;
        }
        $this->_messages[] = is_string($response['error']) && $response['error'] !== ''
            ? $response['error']
            : __('Currency rates can\'t be retrieved.');
        return false;
    }

    /**
     * Make empty rates for provided currencies.
     *
     * @param array $currenciesTo
     * @return array
     */
    private function makeEmptyResponse(array $currenciesTo): array
    {
        return array_fill_keys($currenciesTo, null);
    }

    /**
     * @inheritdoc
     */
    protected function _convert($currencyFrom, $currencyTo)
    {
        return 1;
    }
}
