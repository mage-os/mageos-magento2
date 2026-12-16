<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Theme\Test\Unit\Block\Html\Header;

use Magento\Framework\View\Asset\File;
use Magento\Framework\View\Asset\File\NotFoundException;
use Magento\Framework\View\Asset\Repository;
use Magento\Theme\Block\Html\Header\CriticalCss;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class CriticalCssTest extends TestCase
{
    private const ASSET_URL = 'https://example.com/static/version1/frontend/Magento/luma/en_US/css/critical.css';

    /**
     * @var Repository|Stub
     */
    private $assetRepo;

    /**
     * @var CriticalCss
     */
    private $criticalCss;

    protected function setUp(): void
    {
        $this->assetRepo = $this->createStub(Repository::class);
        $this->assetRepo->method('getUrl')->willReturnCallback(
            fn (string $fileId): string => $fileId === 'css/critical.css' ? self::ASSET_URL : ''
        );
        $this->criticalCss = new CriticalCss($this->assetRepo, 'css/critical.css');
    }

    #[DataProvider('cssDataProvider')]
    public function testRelativeUrlsResolveAgainstTheStylesheet(string $css, string $expected): void
    {
        $asset = $this->createStub(File::class);
        $asset->method('getContent')->willReturn($css);
        $this->assetRepo->method('createAsset')->willReturn($asset);

        $this->assertSame($expected, $this->criticalCss->getCriticalCssData());
    }

    /**
     * @return array
     */
    public static function cssDataProvider(): array
    {
        $base = 'https://example.com/static/version1/frontend/Magento/luma/en_US/';

        return [
            'parent directory, unquoted (Luma)' => [
                '.a{background:url(../images/loader-2.gif) no-repeat}',
                '.a{background:url(' . $base . 'images/loader-2.gif) no-repeat}',
            ],
            'same directory, single quotes' => [
                ".a{src:url('fonts/a.woff2')}",
                ".a{src:url('" . $base . "css/fonts/a.woff2')}",
            ],
            'dot segment, double quotes' => [
                '.a{src:url("./a.png")}',
                '.a{src:url("' . $base . 'css/a.png")}',
            ],
            'whitespace inside the parentheses' => [
                ".a{b:url( ../a.png );c:url(\n'b.png'\n)}",
                '.a{b:url( ' . $base . 'a.png );c:url(' . "\n'" . $base . "css/b.png'\n)}",
            ],
            'uppercase function name' => [
                '.a{b:URL(../a.png)}',
                '.a{b:URL(' . $base . 'a.png)}',
            ],
            'parentheses and the other quote inside a quoted url' => [
                '.a{b:url("a(1).png");c:url(' . "\"it's.png\")}",
                '.a{b:url("' . $base . 'css/a(1).png");c:url("' . $base . "css/it's.png\")}",
            ],
            'escaped quote' => [
                ".a{b:url('it\\'s.png')}",
                ".a{b:url('" . $base . "css/it\\'s.png')}",
            ],
            'query string and fragment are kept as they are' => [
                '.a{src:url(../fonts/a.eot?#iefix);b:url(a.svg#icon);c:url(a.png?p=/x/../y)}',
                '.a{src:url(' . $base . 'fonts/a.eot?#iefix);b:url(' . $base . 'css/a.svg#icon);'
                    . 'c:url(' . $base . 'css/a.png?p=/x/../y)}',
            ],
            'query-only reference keeps the stylesheet path' => [
                '.a{b:url(?v=1)}',
                '.a{b:url(' . $base . 'css/critical.css?v=1)}',
            ],
            'more parents than needed stay inside the host' => [
                '.a{src:url(../../../../../../../../x.png)}',
                '.a{src:url(https://example.com/x.png)}',
            ],
            '@import with a string' => [
                '@import "a.css";@import \'../b.css\' screen;@import url(c.css);',
                '@import "' . $base . 'css/a.css";@import \'' . $base . 'b.css\' screen;'
                    . '@import url(' . $base . 'css/c.css);',
            ],
            'url( inside comments and strings is not a reference' => [
                '/* url(a.png) it\'s */.a:before{content:"url(x)"}[style*="url("]{outline:0}'
                    . '.b{content:\'url(y)\';c:url(b.png)}',
                '/* url(a.png) it\'s */.a:before{content:"url(x)"}[style*="url("]{outline:0}'
                    . '.b{content:\'url(y)\';c:url(' . $base . 'css/b.png)}',
            ],
            '@namespace URIs are compared as strings and stay unchanged' => [
                '@namespace svg url(svg-ns);@namespace "html-ns";.a{b:url(a.png)}',
                '@namespace svg url(svg-ns);@namespace "html-ns";.a{b:url(' . $base . 'css/a.png)}',
            ],
            'absolute, root-relative, protocol-relative, data, fragment and empty are kept' => [
                '.a{b:url(https://cdn.example.com/a.png);c:url(/media/a.png);d:url(//cdn/a.png);'
                    . 'e:url(data:image/png;base64,AAAA);f:url(#mask);g:url("");h:URL(HTTP://x/a.png)}'
                    . '@import "https://cdn.example.com/a.css";',
                '.a{b:url(https://cdn.example.com/a.png);c:url(/media/a.png);d:url(//cdn/a.png);'
                    . 'e:url(data:image/png;base64,AAAA);f:url(#mask);g:url("");h:URL(HTTP://x/a.png)}'
                    . '@import "https://cdn.example.com/a.css";',
            ],
            'no url() at all' => ['body{margin:0}', 'body{margin:0}'],
        ];
    }

    /**
     * A data: URI of 1 MB must neither exhaust the PCRE stack nor blank the critical CSS.
     *
     * @param string $quote
     */
    #[DataProvider('quoteDataProvider')]
    public function testLargeDataUriIsKeptAndFollowingUrlsAreResolved(string $quote): void
    {
        $dataUri = $quote . 'data:font/woff2;base64,' . str_repeat('A', 1024 * 1024) . $quote;
        $asset = $this->createStub(File::class);
        $asset->method('getContent')->willReturn('@font-face{src:url(' . $dataUri . ')}.a{b:url(a.png)}');
        $this->assetRepo->method('createAsset')->willReturn($asset);

        $this->assertSame(
            '@font-face{src:url(' . $dataUri . ')}.a{b:url(' . dirname(self::ASSET_URL) . '/a.png)}',
            $this->criticalCss->getCriticalCssData()
        );
    }

    /**
     * @return array
     */
    public static function quoteDataProvider(): array
    {
        return ['double quotes' => ['"'], 'single quotes' => ["'"], 'unquoted' => ['']];
    }

    public function testUnquotedUrlIsQuotedWhenTheBaseUrlNeedsIt(): void
    {
        $assetRepo = $this->createStub(Repository::class);
        $assetRepo->method('getUrl')->willReturn('https://example.com/my static/css/critical.css');
        $asset = $this->createStub(File::class);
        $asset->method('getContent')->willReturn('.a{b:url(a.png)}');
        $assetRepo->method('createAsset')->willReturn($asset);

        $this->assertSame(
            '.a{b:url("https://example.com/my static/css/a.png")}',
            (new CriticalCss($assetRepo, 'css/critical.css'))->getCriticalCssData()
        );
    }

    public function testMissingFileReturnsEmptyString(): void
    {
        $this->assetRepo->method('createAsset')->willThrowException(new NotFoundException());

        $this->assertSame('', $this->criticalCss->getCriticalCssData());
    }
}
