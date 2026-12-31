<?php
/**
 * Copyright 2026 Mage-OS Association
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\GraphQlCache\Model\Plugin\App\PageCache;

use Laminas\Http\Header\HeaderInterface;
use Magento\Framework\App\Http\Context;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Request\Http as RequestHttp;
use Magento\Framework\App\Response\Http as ResponseHttp;
use Magento\GraphQlCache\Model\CacheId\CacheIdCalculator;
use Magento\PageCache\Model\Config;
use Traversable;

/**
 * Enforces GraphQL cache bypass and validation rules for the built-in full page cache.
 *
 * Mirrors the Varnish VCL rules so authenticated Bearer requests without X-Magento-Cache-Id
 * bypass the built-in cache, mismatched X-Magento-Cache-Id responses are not cached, and
 * mismatched X-Magento-Vary cookies are never poisoned by guest responses.
 */
class KernelPlugin
{
    /**
     * @param Config $config
     * @param RequestHttp $request
     * @param Context $context
     */
    public function __construct(
        private readonly Config $config,
        private readonly RequestHttp $request,
        private readonly Context $context
    ) {
    }

    /**
     * Bypass built-in cache lookup for Bearer-authenticated GraphQL requests without X-Magento-Cache-Id.
     *
     * @param Kernel $subject
     * @param \Closure $proceed
     * @return ResponseHttp|false
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundLoad(Kernel $subject, \Closure $proceed)
    {
        if ($this->isBuiltInCacheEnabled()
            && $this->isGetOrHead()
            && $this->isBearerAuthorized()
            && $this->getHeaderValue(CacheIdCalculator::CACHE_ID_HEADER) === ''
        ) {
            return false;
        }

        return $proceed();
    }

    /**
     * Skip storing GraphQL responses when cache rules disallow caching under the request key.
     *
     * @param Kernel $subject
     * @param \Closure $proceed
     * @param ResponseHttp $response
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundProcess(Kernel $subject, \Closure $proceed, ResponseHttp $response): void
    {
        if (!$this->isBuiltInCacheEnabled() || !$this->isGetOrHead()) {
            $proceed($response);
            return;
        }

        if ($this->shouldSkipSave($response)) {
            if ($this->isPublicCacheableResponse($response)) {
                $response->setNoCacheHeaders();
            }
            return;
        }

        $proceed($response);
    }

    /**
     * Determine whether built-in full page cache is currently enabled.
     *
     * @return bool
     */
    private function isBuiltInCacheEnabled(): bool
    {
        return $this->config->isEnabled() && $this->config->getType() === Config::BUILT_IN;
    }

    /**
     * Check whether the current HTTP method is eligible for full page caching.
     *
     * @return bool
     */
    private function isGetOrHead(): bool
    {
        return $this->request->isGet() || $this->request->isHead();
    }

    /**
     * Determine whether saving this response to the built-in cache must be skipped.
     *
     * @param ResponseHttp $response
     * @return bool
     */
    private function shouldSkipSave(ResponseHttp $response): bool
    {
        $requestCacheId = $this->getHeaderValue(CacheIdCalculator::CACHE_ID_HEADER);

        if ($requestCacheId === '' && $this->isBearerAuthorized()) {
            return true;
        }

        if ($requestCacheId !== '') {
            $responseCacheIdHeader = $response->getHeader(CacheIdCalculator::CACHE_ID_HEADER);
            $responseCacheId = $responseCacheIdHeader instanceof HeaderInterface
                ? trim($responseCacheIdHeader->getFieldValue())
                : '';
            return $requestCacheId !== $responseCacheId;
        }

        $rawVary = $this->request->get(ResponseHttp::COOKIE_VARY_STRING);
        $requestVary = is_string($rawVary) ? $rawVary : '';
        if ($requestVary !== '') {
            return $requestVary !== (string)$this->context->getVaryString();
        }

        return $this->responseSetsVaryCookie($response);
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

    /**
     * Check whether the response is marked publicly cacheable with s-maxage.
     *
     * @param ResponseHttp $response
     * @return bool
     */
    private function isPublicCacheableResponse(ResponseHttp $response): bool
    {
        $cacheControlHeader = $response->getHeader('Cache-Control');
        return $cacheControlHeader instanceof HeaderInterface
            && preg_match('/public.*s-maxage=(\d+)/', $cacheControlHeader->getFieldValue()) === 1;
    }

    /**
     * Check whether any Set-Cookie response header sets X-Magento-Vary.
     *
     * @param ResponseHttp $response
     * @return bool
     */
    private function responseSetsVaryCookie(ResponseHttp $response): bool
    {
        $setCookieHeader = $response->getHeader('Set-Cookie');
        if ($setCookieHeader === false) {
            return false;
        }

        $headers = $setCookieHeader instanceof Traversable ? $setCookieHeader : [$setCookieHeader];
        foreach ($headers as $header) {
            if ($header instanceof HeaderInterface
                && str_contains($header->getFieldValue(), ResponseHttp::COOKIE_VARY_STRING . '=')
            ) {
                return true;
            }
        }

        return false;
    }
}
