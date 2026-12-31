<?php
/**
 * Copyright 2026 Mage-OS Association
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\GraphQlCache\Test\Unit\Model\Plugin\App\PageCache;

use Laminas\Uri\Http as UriHttp;
use Magento\Framework\App\PageCache\Identifier;
use Magento\Framework\App\Request\Http as RequestHttp;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\GraphQlCache\Model\CacheId\CacheIdCalculator;
use Magento\GraphQlCache\Model\Plugin\App\PageCache\IdentifierForSavePlugin;
use Magento\PageCache\Model\App\Request\Http\IdentifierForSave;
use Magento\PageCache\Model\Config;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for IdentifierForSavePlugin.
 */
class IdentifierForSavePluginTest extends TestCase
{
    /**
     * @var RequestHttp|MockObject
     */
    private $request;

    /**
     * @var Identifier|MockObject
     */
    private $identifier;

    /**
     * @var Config|MockObject
     */
    private $config;

    /**
     * @var IdentifierForSave|MockObject
     */
    private $identifierForSave;

    /**
     * @var IdentifierForSavePlugin
     */
    private IdentifierForSavePlugin $plugin;

    protected function setUp(): void
    {
        $this->request = $this->createMock(RequestHttp::class);
        $this->identifier = $this->createMock(Identifier::class);
        $this->config = $this->createMock(Config::class);
        $this->identifierForSave = $this->createMock(IdentifierForSave::class);

        $this->identifier->method('getMarketingParameterPatterns')->willReturn([]);

        $this->plugin = new IdentifierForSavePlugin(
            $this->request,
            $this->identifier,
            new Json(),
            $this->config
        );
    }

    public function testReturnsOriginalResultWhenCacheDisabled(): void
    {
        $this->config->method('isEnabled')->willReturn(false);

        $this->assertSame('original', $this->plugin->afterGetValue($this->identifierForSave, 'original'));
    }

    public function testReturnsOriginalResultForVarnish(): void
    {
        $this->config->method('isEnabled')->willReturn(true);
        $this->config->method('getType')->willReturn(Config::VARNISH);

        $this->assertSame('original', $this->plugin->afterGetValue($this->identifierForSave, 'original'));
    }

    public function testReturnsOriginalResultWhenNoGraphQlHeadersPresent(): void
    {
        $this->enableBuiltInCache();
        $this->mockHeaders([]);

        $this->assertSame('original', $this->plugin->afterGetValue($this->identifierForSave, 'original'));
    }

    public function testCacheIdKeyIgnoresVaryCookieAndSeparatesAuthorizedState(): void
    {
        $pluginGuest = $this->createPluginWithHeaders([
            CacheIdCalculator::CACHE_ID_HEADER => 'same-cache-id',
        ]);
        $pluginAuth = $this->createPluginWithHeaders([
            CacheIdCalculator::CACHE_ID_HEADER => 'same-cache-id',
            'Authorization' => 'Bearer token123',
        ]);
        $pluginLowerAuth = $this->createPluginWithHeaders([
            CacheIdCalculator::CACHE_ID_HEADER => 'same-cache-id',
            'Authorization' => 'bearer token123',
        ]);
        $pluginGuestDifferentVary = $this->createPluginWithHeaders([
            CacheIdCalculator::CACHE_ID_HEADER => 'same-cache-id',
        ]);

        $guestKey = $pluginGuest->afterGetValue($this->identifierForSave, 'vary-hash-a');
        $guestKeyDifferentVary = $pluginGuestDifferentVary->afterGetValue($this->identifierForSave, 'vary-hash-b');
        $authKey = $pluginAuth->afterGetValue($this->identifierForSave, 'vary-hash-a');
        $lowerAuthKey = $pluginLowerAuth->afterGetValue($this->identifierForSave, 'vary-hash-a');

        $this->assertSame($guestKey, $guestKeyDifferentVary);
        $this->assertNotSame($guestKey, $authKey);
        $this->assertSame($authKey, $lowerAuthKey);
    }

    public function testDifferentCacheIdsProduceDifferentKeys(): void
    {
        $pluginA = $this->createPluginWithHeaders([
            CacheIdCalculator::CACHE_ID_HEADER => 'guest-cache-id',
        ]);
        $pluginB = $this->createPluginWithHeaders([
            CacheIdCalculator::CACHE_ID_HEADER => 'customer-cache-id',
        ]);

        $this->assertNotSame(
            $pluginA->afterGetValue($this->identifierForSave, 'original'),
            $pluginB->afterGetValue($this->identifierForSave, 'original')
        );
    }

    public function testStoreAndCurrencyHeadersVaryKeyWithAndWithoutCacheId(): void
    {
        $pluginStoreA = $this->createPluginWithHeaders(['Store' => 'default', 'Content-Currency' => 'USD']);
        $pluginStoreB = $this->createPluginWithHeaders(['Store' => 'french', 'Content-Currency' => 'USD']);
        $pluginCurrB = $this->createPluginWithHeaders(['Store' => 'default', 'Content-Currency' => 'EUR']);

        $keyA = $pluginStoreA->afterGetValue($this->identifierForSave, 'base');
        $keyB = $pluginStoreB->afterGetValue($this->identifierForSave, 'base');
        $keyC = $pluginCurrB->afterGetValue($this->identifierForSave, 'base');

        $this->assertNotSame($keyA, $keyB);
        $this->assertNotSame($keyA, $keyC);
        $this->assertNotSame($keyB, $keyC);

        $withIdStoreA = $this->createPluginWithHeaders([
            CacheIdCalculator::CACHE_ID_HEADER => 'same-cache-id',
            'Store' => 'default',
            'Content-Currency' => 'USD',
        ]);
        $withIdStoreB = $this->createPluginWithHeaders([
            CacheIdCalculator::CACHE_ID_HEADER => 'same-cache-id',
            'Store' => 'french',
            'Content-Currency' => 'USD',
        ]);
        $withIdCurrB = $this->createPluginWithHeaders([
            CacheIdCalculator::CACHE_ID_HEADER => 'same-cache-id',
            'Store' => 'default',
            'Content-Currency' => 'EUR',
        ]);

        $idKeyA = $withIdStoreA->afterGetValue($this->identifierForSave, 'base');
        $idKeyB = $withIdStoreB->afterGetValue($this->identifierForSave, 'base');
        $idKeyC = $withIdCurrB->afterGetValue($this->identifierForSave, 'base');

        $this->assertNotSame($idKeyA, $idKeyB);
        $this->assertNotSame($idKeyA, $idKeyC);
        $this->assertNotSame($idKeyB, $idKeyC);
    }

    public function testQueryParameterSortingProducesSameKeyWithCacheId(): void
    {
        $headers = [CacheIdCalculator::CACHE_ID_HEADER => 'same-cache-id'];
        $pluginAB = $this->createPluginWithHeaders(
            $headers,
            'https://app.mageos-contrib.test/graphql?a=1&b=2'
        );
        $pluginBA = $this->createPluginWithHeaders(
            $headers,
            'https://app.mageos-contrib.test/graphql?b=2&a=1'
        );

        $this->assertSame(
            $pluginAB->afterGetValue($this->identifierForSave, 'base'),
            $pluginBA->afterGetValue($this->identifierForSave, 'base')
        );
    }

    public function testSchemeSeparatesKeyWithCacheId(): void
    {
        $headers = [CacheIdCalculator::CACHE_ID_HEADER => 'same-cache-id'];
        $pluginHttps = $this->createPluginWithHeaders(
            $headers,
            'https://app.mageos-contrib.test/graphql?a=1',
            true
        );
        $pluginHttp = $this->createPluginWithHeaders(
            $headers,
            'http://app.mageos-contrib.test/graphql?a=1',
            false
        );

        $this->assertNotSame(
            $pluginHttps->afterGetValue($this->identifierForSave, 'base'),
            $pluginHttp->afterGetValue($this->identifierForSave, 'base')
        );
    }

    public function testMarketingParametersAreStrippedWithCacheId(): void
    {
        $identifier = $this->createMock(Identifier::class);
        $identifier->method('getMarketingParameterPatterns')->willReturn(['/([?&])utm_source=[^&]+&?/']);

        $headers = [CacheIdCalculator::CACHE_ID_HEADER => 'same-cache-id'];
        $pluginWithUtm = $this->createPluginWithHeaders(
            $headers,
            'https://app.mageos-contrib.test/graphql?a=1&utm_source=email',
            true,
            $identifier
        );
        $pluginClean = $this->createPluginWithHeaders(
            $headers,
            'https://app.mageos-contrib.test/graphql?a=1',
            true,
            $identifier
        );

        $this->assertSame(
            $pluginWithUtm->afterGetValue($this->identifierForSave, 'base'),
            $pluginClean->afterGetValue($this->identifierForSave, 'base')
        );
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
     * @param array<string, string> $headers
     * @param string $uriString
     * @param bool $isSecure
     * @param Identifier|null $identifier
     */
    private function createPluginWithHeaders(
        array $headers,
        string $uriString = 'https://app.mageos-contrib.test/graphql?b=2&a=1',
        bool $isSecure = true,
        ?Identifier $identifier = null
    ): IdentifierForSavePlugin {
        $uri = new UriHttp($uriString);
        $request = $this->createMock(RequestHttp::class);
        $request->method('isSecure')->willReturn($isSecure);
        $request->method('getUriString')->willReturn((string)$uri);
        $request->method('getUri')->willReturn($uri);
        $request->method('getHeader')->willReturnCallback(
            static fn(string $name) => $headers[$name] ?? false
        );

        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->willReturn(true);
        $config->method('getType')->willReturn(Config::BUILT_IN);

        return new IdentifierForSavePlugin(
            $request,
            $identifier ?? $this->identifier,
            new Json(),
            $config
        );
    }
}
