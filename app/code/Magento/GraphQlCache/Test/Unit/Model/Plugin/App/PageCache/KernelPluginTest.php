<?php
/**
 * Copyright 2026 Mage-OS Association
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\GraphQlCache\Test\Unit\Model\Plugin\App\PageCache;

use ArrayIterator;
use Laminas\Http\Header\GenericHeader;
use Magento\Framework\App\Http\Context;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Request\Http as RequestHttp;
use Magento\Framework\App\Response\Http as ResponseHttp;
use Magento\GraphQlCache\Model\CacheId\CacheIdCalculator;
use Magento\GraphQlCache\Model\Plugin\App\PageCache\KernelPlugin;
use Magento\PageCache\Model\Config;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for KernelPlugin.
 */
class KernelPluginTest extends TestCase
{
    /**
     * @var Config|MockObject
     */
    private $config;

    /**
     * @var RequestHttp|MockObject
     */
    private $request;

    /**
     * @var Context|MockObject
     */
    private $context;

    /**
     * @var Kernel|MockObject
     */
    private $kernel;

    /**
     * @var KernelPlugin
     */
    private KernelPlugin $plugin;

    protected function setUp(): void
    {
        $this->config = $this->createMock(Config::class);
        $this->request = $this->createMock(RequestHttp::class);
        $this->request->method('isGet')->willReturn(true);
        $this->context = $this->createMock(Context::class);
        $this->kernel = $this->createMock(Kernel::class);

        $this->plugin = new KernelPlugin(
            $this->config,
            $this->request,
            $this->context
        );
    }

    public function testAroundLoadPassesThroughWhenCacheDisabled(): void
    {
        $this->config->method('isEnabled')->willReturn(false);
        $expected = $this->createMock(ResponseHttp::class);

        $result = $this->plugin->aroundLoad($this->kernel, static fn() => $expected);

        $this->assertSame($expected, $result);
    }

    public function testAroundLoadPassesThroughForVarnish(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->config->method('getType')->willReturn(Config::VARNISH);
        $expected = $this->createMock(ResponseHttp::class);

        $result = $this->plugin->aroundLoad($this->kernel, static fn() => $expected);

        $this->assertSame($expected, $result);
    }

    public function testAroundLoadBypassesBearerRequestWithoutCacheId(): void
    {
        $this->enableBuiltInCache();
        $this->mockHeaders(['Authorization' => 'Bearer abc123']);

        $called = false;
        $result = $this->plugin->aroundLoad(
            $this->kernel,
            static function () use (&$called) {
                $called = true;
                return 'should-not-run';
            }
        );

        $this->assertFalse($result);
        $this->assertFalse($called);
    }

    public function testAroundLoadBypassesLowercaseBearerWithoutCacheId(): void
    {
        $this->enableBuiltInCache();
        $this->mockHeaders(['Authorization' => 'bearer abc123']);

        $result = $this->plugin->aroundLoad($this->kernel, static fn() => 'should-not-run');

        $this->assertFalse($result);
    }

    public function testAroundLoadProceedsForBearerRequestWithCacheId(): void
    {
        $this->enableBuiltInCache();
        $this->mockHeaders([
            'Authorization' => 'Bearer abc123',
            CacheIdCalculator::CACHE_ID_HEADER => 'customer-cache-id',
        ]);
        $expected = $this->createMock(ResponseHttp::class);

        $result = $this->plugin->aroundLoad($this->kernel, static fn() => $expected);

        $this->assertSame($expected, $result);
    }

    public function testAroundLoadProceedsForGuestRequest(): void
    {
        $this->enableBuiltInCache();
        $this->mockHeaders([]);
        $expected = $this->createMock(ResponseHttp::class);

        $result = $this->plugin->aroundLoad($this->kernel, static fn() => $expected);

        $this->assertSame($expected, $result);
    }

    public function testAroundProcessSkipsSaveForBearerWithoutCacheId(): void
    {
        $this->enableBuiltInCache();
        $this->mockHeaders(['Authorization' => 'Bearer abc123']);

        $response = $this->createPublicResponse();
        $response->expects($this->once())->method('setNoCacheHeaders');

        $called = false;
        $this->plugin->aroundProcess(
            $this->kernel,
            static function () use (&$called): void {
                $called = true;
            },
            $response
        );

        $this->assertFalse($called);
    }

    public function testAroundProcessSkipsSaveWhenCacheIdMismatches(): void
    {
        $this->enableBuiltInCache();
        $this->mockHeaders([
            'Authorization' => 'Bearer abc123',
            CacheIdCalculator::CACHE_ID_HEADER => 'guest-cache-id',
        ]);

        $response = $this->createPublicResponse([
            CacheIdCalculator::CACHE_ID_HEADER => new GenericHeader(
                CacheIdCalculator::CACHE_ID_HEADER,
                'customer-cache-id'
            ),
        ]);
        $response->expects($this->once())->method('setNoCacheHeaders');

        $called = false;
        $this->plugin->aroundProcess(
            $this->kernel,
            static function () use (&$called): void {
                $called = true;
            },
            $response
        );

        $this->assertFalse($called);
    }

    public function testAroundProcessSkipsSaveWhenResponseMissingCacheId(): void
    {
        $this->enableBuiltInCache();
        $this->mockHeaders([
            CacheIdCalculator::CACHE_ID_HEADER => 'requested-cache-id',
        ]);

        $response = $this->createPublicResponse();
        $response->expects($this->once())->method('setNoCacheHeaders');

        $called = false;
        $this->plugin->aroundProcess(
            $this->kernel,
            static function () use (&$called): void {
                $called = true;
            },
            $response
        );

        $this->assertFalse($called);
    }

    public function testAroundProcessProceedsWhenCacheIdMatches(): void
    {
        $this->enableBuiltInCache();
        $this->mockHeaders([
            'Authorization' => 'Bearer abc123',
            CacheIdCalculator::CACHE_ID_HEADER => 'customer-cache-id',
        ]);

        $response = $this->createPublicResponse([
            CacheIdCalculator::CACHE_ID_HEADER => new GenericHeader(
                CacheIdCalculator::CACHE_ID_HEADER,
                'customer-cache-id'
            ),
        ]);
        $response->expects($this->never())->method('setNoCacheHeaders');

        $called = false;
        $this->plugin->aroundProcess(
            $this->kernel,
            static function () use (&$called): void {
                $called = true;
            },
            $response
        );

        $this->assertTrue($called);
    }

    public function testAroundProcessSkipsSaveWhenVaryCookieMismatchesContext(): void
    {
        $this->enableBuiltInCache();
        $this->mockHeaders([]);
        $this->request->method('get')->with(ResponseHttp::COOKIE_VARY_STRING)->willReturn('customer-vary');
        $this->context->method('getVaryString')->willReturn(null);

        $response = $this->createPublicResponse();
        $response->expects($this->once())->method('setNoCacheHeaders');

        $called = false;
        $this->plugin->aroundProcess(
            $this->kernel,
            static function () use (&$called): void {
                $called = true;
            },
            $response
        );

        $this->assertFalse($called);
    }

    public function testAroundProcessProceedsWhenVaryCookieMatchesContext(): void
    {
        $this->enableBuiltInCache();
        $this->mockHeaders([]);
        $this->request->method('get')->with(ResponseHttp::COOKIE_VARY_STRING)->willReturn('customer-vary');
        $this->context->method('getVaryString')->willReturn('customer-vary');

        $response = $this->createPublicResponse();
        $response->expects($this->never())->method('setNoCacheHeaders');

        $called = false;
        $this->plugin->aroundProcess(
            $this->kernel,
            static function () use (&$called): void {
                $called = true;
            },
            $response
        );

        $this->assertTrue($called);
    }

    public function testAroundProcessSkipsSaveWhenResponseSetsVaryCookieWithoutRequestVary(): void
    {
        $this->enableBuiltInCache();
        $this->mockHeaders([]);
        $this->request->method('get')->with(ResponseHttp::COOKIE_VARY_STRING)->willReturn(null);

        $response = $this->createPublicResponse([
            'Set-Cookie' => new ArrayIterator([
                new GenericHeader('Set-Cookie', 'PHPSESSID=abc; path=/'),
                new GenericHeader('Set-Cookie', ResponseHttp::COOKIE_VARY_STRING . '=xyz; path=/'),
            ]),
        ]);
        $response->expects($this->once())->method('setNoCacheHeaders');

        $called = false;
        $this->plugin->aroundProcess(
            $this->kernel,
            static function () use (&$called): void {
                $called = true;
            },
            $response
        );

        $this->assertFalse($called);
    }

    public function testAroundProcessProceedsForGuestWithNonEmptyContextVary(): void
    {
        $this->enableBuiltInCache();
        $this->mockHeaders(['Store' => 'french']);
        $this->request->method('get')->with(ResponseHttp::COOKIE_VARY_STRING)->willReturn(null);
        $this->context->method('getVaryString')->willReturn('store-french-vary');

        $response = $this->createPublicResponse();
        $response->expects($this->never())->method('setNoCacheHeaders');

        $called = false;
        $this->plugin->aroundProcess(
            $this->kernel,
            static function () use (&$called): void {
                $called = true;
            },
            $response
        );

        $this->assertTrue($called);
    }

    public function testAroundProcessDoesNotOverrideNoCacheHeaders(): void
    {
        $this->enableBuiltInCache();
        $this->mockHeaders(['Authorization' => 'Bearer abc123']);

        $response = $this->createMock(ResponseHttp::class);
        $response->method('getHeader')
            ->willReturnMap([
                ['Cache-Control', new GenericHeader('Cache-Control', 'no-store, no-cache, must-revalidate')],
            ]);
        $response->expects($this->never())->method('setNoCacheHeaders');

        $called = false;
        $this->plugin->aroundProcess(
            $this->kernel,
            static function () use (&$called): void {
                $called = true;
            },
            $response
        );

        $this->assertFalse($called);
    }

    public function testAroundProcessPassesThroughForVarnish(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->config->method('getType')->willReturn(Config::VARNISH);

        $response = $this->createMock(ResponseHttp::class);
        $response->expects($this->never())->method('setNoCacheHeaders');

        $called = false;
        $this->plugin->aroundProcess(
            $this->kernel,
            static function () use (&$called): void {
                $called = true;
            },
            $response
        );

        $this->assertTrue($called);
    }

    public function testAroundProcessPassesThroughWhenCacheDisabled(): void
    {
        $this->config->method('isEnabled')->willReturn(false);

        $response = $this->createMock(ResponseHttp::class);
        $response->expects($this->never())->method('setNoCacheHeaders');

        $called = false;
        $this->plugin->aroundProcess(
            $this->kernel,
            static function () use (&$called): void {
                $called = true;
            },
            $response
        );

        $this->assertTrue($called);
    }

    public function testAroundProcessSkipsSaveForSingleSetCookieVaryHeader(): void
    {
        $this->enableBuiltInCache();
        $this->mockHeaders([]);
        $this->request->method('get')->with(ResponseHttp::COOKIE_VARY_STRING)->willReturn(null);

        $response = $this->createPublicResponse([
            'Set-Cookie' => new GenericHeader('Set-Cookie', ResponseHttp::COOKIE_VARY_STRING . '=xyz; path=/'),
        ]);
        $response->expects($this->once())->method('setNoCacheHeaders');

        $called = false;
        $this->plugin->aroundProcess(
            $this->kernel,
            static function () use (&$called): void {
                $called = true;
            },
            $response
        );

        $this->assertFalse($called);
    }

    public function testAroundLoadAndProcessTreatNonBearerAuthAsGuest(): void
    {
        $this->enableBuiltInCache();
        $this->mockHeaders(['Authorization' => 'Basic dXNlcjpwYXNz']);
        $this->request->method('get')->with(ResponseHttp::COOKIE_VARY_STRING)->willReturn(null);

        $expected = $this->createMock(ResponseHttp::class);
        $this->assertSame($expected, $this->plugin->aroundLoad($this->kernel, static fn() => $expected));

        $response = $this->createPublicResponse();
        $response->expects($this->never())->method('setNoCacheHeaders');

        $called = false;
        $this->plugin->aroundProcess(
            $this->kernel,
            static function () use (&$called): void {
                $called = true;
            },
            $response
        );

        $this->assertTrue($called);
    }

    public function testAroundProcessMatchingCacheIdTakesPrecedenceOverMismatchedVaryCookie(): void
    {
        $this->enableBuiltInCache();
        $this->mockHeaders([
            'Authorization' => 'Bearer abc123',
            CacheIdCalculator::CACHE_ID_HEADER => 'customer-cache-id',
        ]);
        $this->request->method('get')->with(ResponseHttp::COOKIE_VARY_STRING)->willReturn('stale-vary');
        $this->context->method('getVaryString')->willReturn('different-vary');

        $response = $this->createPublicResponse([
            CacheIdCalculator::CACHE_ID_HEADER => new GenericHeader(
                CacheIdCalculator::CACHE_ID_HEADER,
                'customer-cache-id'
            ),
        ]);
        $response->expects($this->never())->method('setNoCacheHeaders');

        $called = false;
        $this->plugin->aroundProcess(
            $this->kernel,
            static function () use (&$called): void {
                $called = true;
            },
            $response
        );

        $this->assertTrue($called);
    }

    public function testAroundLoadAndProcessPassThroughForPostRequest(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->willReturn(true);
        $config->method('getType')->willReturn(Config::BUILT_IN);

        $request = $this->createMock(RequestHttp::class);
        $request->method('isGet')->willReturn(false);
        $request->method('isHead')->willReturn(false);
        $request->method('getHeader')->willReturn('Bearer abc123');

        $plugin = new KernelPlugin($config, $request, $this->context);

        $expected = $this->createMock(ResponseHttp::class);
        $this->assertSame($expected, $plugin->aroundLoad($this->kernel, static fn() => $expected));

        $response = $this->createPublicResponse();
        $response->expects($this->never())->method('setNoCacheHeaders');

        $called = false;
        $plugin->aroundProcess(
            $this->kernel,
            static function () use (&$called): void {
                $called = true;
            },
            $response
        );

        $this->assertTrue($called);
    }

    public function testAroundProcessHandlesNonStringVaryParamSafely(): void
    {
        $this->enableBuiltInCache();
        $this->mockHeaders([]);
        $this->request->method('get')->with(ResponseHttp::COOKIE_VARY_STRING)->willReturn(['invalid']);

        $response = $this->createPublicResponse();
        $response->expects($this->never())->method('setNoCacheHeaders');

        $called = false;
        $this->plugin->aroundProcess(
            $this->kernel,
            static function () use (&$called): void {
                $called = true;
            },
            $response
        );

        $this->assertTrue($called);
    }

    private function enableBuiltInCache(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->config->method('getType')->willReturn(Config::BUILT_IN);
    }

    /**
     * @param array<string, string> $headers
     */
    private function mockHeaders(array $headers): void
    {
        $this->request->method('getHeader')->willReturnCallback(
            static fn(string $name) => $headers[$name] ?? false
        );
    }

    /**
     * @param array<string, mixed> $extraHeaders
     */
    private function createPublicResponse(array $extraHeaders = []): ResponseHttp&MockObject
    {
        $headers = array_merge(
            ['Cache-Control' => new GenericHeader('Cache-Control', 'max-age=86400, public, s-maxage=86400')],
            $extraHeaders
        );

        $response = $this->createMock(ResponseHttp::class);
        $response->method('getHeader')->willReturnCallback(
            static fn(string $name) => $headers[$name] ?? false
        );

        return $response;
    }
}
