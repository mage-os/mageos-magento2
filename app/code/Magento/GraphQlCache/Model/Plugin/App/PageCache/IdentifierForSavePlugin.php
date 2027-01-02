<?php
/**
 * Copyright 2026 Mage-OS Association
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\GraphQlCache\Model\Plugin\App\PageCache;

use Laminas\Uri\Http as UriHttp;
use Magento\Framework\App\PageCache\Identifier;
use Magento\Framework\App\Request\Http as RequestHttp;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\GraphQlCache\Model\CacheId\CacheIdCalculator;
use Magento\PageCache\Model\App\Request\Http\IdentifierForSave;
use Magento\PageCache\Model\Config;

/**
 * Adds GraphQL header variation to IdentifierForSave keys for the built-in full page cache.
 *
 * Mirrors process_graphql_headers in the Varnish VCL templates when X-Magento-Cache-Id,
 * Authorization: Bearer, Store, or Content-Currency headers are present.
 */
class IdentifierForSavePlugin
{
    /**
     * @param RequestHttp $request
     * @param Identifier $identifier
     * @param Json $serializer
     * @param Config $config
     */
    public function __construct(
        private readonly RequestHttp $request,
        private readonly Identifier $identifier,
        private readonly Json $serializer,
        private readonly Config $config
    ) {
    }

    /**
     * Vary built-in GraphQL page cache identifier by GraphQL cache headers.
     *
     * @param IdentifierForSave $subject
     * @param string $result
     * @return string
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterGetValue(IdentifierForSave $subject, string $result): string
    {
        if (!$this->config->isEnabled() || $this->config->getType() !== Config::BUILT_IN) {
            return $result;
        }

        $cacheId = $this->getHeaderValue(CacheIdCalculator::CACHE_ID_HEADER);
        $store = $this->getHeaderValue('Store');
        $currency = $this->getHeaderValue('Content-Currency');

        if ($cacheId !== '') {
            $data = [
                'secure' => $this->request->isSecure(),
                'uri' => $this->normalizeUri(),
                'cache_id' => $cacheId,
                'authorized' => $this->isBearerAuthorized(),
                'store' => $store,
                'currency' => $currency,
            ];

            return hash('sha256', $this->serializer->serialize($data));
        }

        if ($store !== '' || $currency !== '') {
            return hash(
                'sha256',
                $this->serializer->serialize([
                    'base' => $result,
                    'store' => $store,
                    'currency' => $currency,
                ])
            );
        }

        return $result;
    }

    /**
     * Normalize request URI by removing marketing parameters and sorting query parameters.
     *
     * @return array{0: string, 1: string}
     */
    private function normalizeUri(): array
    {
        $originalUrl = (string)$this->request->getUriString();
        $pattern = $this->identifier->getMarketingParameterPatterns();
        $replace = array_fill(0, count($pattern), '');
        $url = $pattern ? (string)preg_replace($pattern, $replace, $originalUrl) : $originalUrl;
        if ($url === '') {
            return ['', ''];
        }

        $baseUrl = (string)strtok($url, '?');
        if (!str_contains($url, '?')) {
            return [$baseUrl, ''];
        }

        $query = $url === $originalUrl
            ? $this->request->getUri()->getQueryAsArray()
            : (new UriHttp($url))->getQueryAsArray();
        if (!empty($query)) {
            ksort($query);
            $queryString = http_build_query($query);
        } else {
            $queryString = '';
        }

        return [$baseUrl, $queryString];
    }

    /**
     * Check whether the request has an Authorization: Bearer header.
     *
     * @return bool
     */
    private function isBearerAuthorized(): bool
    {
        $authorization = $this->getHeaderValue('Authorization');
        return $authorization !== '' && preg_match('/^Bearer\b/i', $authorization) === 1;
    }

    /**
     * Return trimmed string value of a request header or empty string when absent.
     *
     * @param string $name
     * @return string
     */
    private function getHeaderValue(string $name): string
    {
        $value = $this->request->getHeader($name);
        return is_string($value) ? trim($value) : '';
    }
}
