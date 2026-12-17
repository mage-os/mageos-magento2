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
    private const BASE_URL = 'https://example.com/static/version1/frontend/Magento/luma/en_US/';

    private const ASSET_URL = self::BASE_URL . 'css/critical.css';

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
            fn (string $fileId): string => self::BASE_URL . str_replace('::', '/', $fileId)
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
            'whitespace inside the quotes is ignored' => [
                '.a{b:url(" /media/a.png ");c:url( " https://cdn.example.com/a.png " );'
                    . "d:url(' data:image/png;base64,AAAA ');e:url(\"\t../a.png \")}",
                '.a{b:url(" /media/a.png ");c:url( " https://cdn.example.com/a.png " );'
                    . "d:url(' data:image/png;base64,AAAA ');e:url(\"" . $base . 'a.png")}',
            ],
            'escaped quote outside a string does not start one' => [
                ".a\\'b{}[style*='url(logo.png)']{display:none}.c\\\"d{}.e{f:url(logo.png)}",
                ".a\\'b{}[style*='url(logo.png)']{display:none}.c\\\"d{}.e{f:url(" . $base . 'css/logo.png)}',
            ],
            'escapes in an unquoted url are decoded' => [
                '.a{b:url(my\\ image.png);c:url(\\2f media/a.png);d:url(\\2e\\2e/a.png)}',
                '.a{b:url("' . $base . 'css/my image.png");c:url(\\2f media/a.png);d:url(' . $base . 'a.png)}',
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

    /**
     * Characters of the static URL that are special in CSS are escaped or quoted.
     *
     * @param string $css
     * @param string $expected
     */
    #[DataProvider('specialBaseUrlDataProvider')]
    public function testSpecialCharactersInTheBaseUrlAreSerialized(string $css, string $expected): void
    {
        $assetRepo = $this->createStub(Repository::class);
        $assetRepo->method('getUrl')->willReturnCallback(
            fn (string $fileId): string => "https://example.com/o'neil static/" . $fileId
        );
        $asset = $this->createStub(File::class);
        $asset->method('getContent')->willReturn($css);
        $assetRepo->method('createAsset')->willReturn($asset);

        $this->assertSame($expected, (new CriticalCss($assetRepo, 'css/critical.css'))->getCriticalCssData());
    }

    /**
     * @return array
     */
    public static function specialBaseUrlDataProvider(): array
    {
        $base = "https://example.com/o'neil static/";

        return [
            'unquoted' => ['.a{b:url(a.png)}', '.a{b:url("' . $base . 'css/a.png")}'],
            'double quotes' => ['.a{b:url("a.png")}', '.a{b:url("' . $base . 'css/a.png")}'],
            'single quotes' => [
                ".a{b:url('a.png')}",
                ".a{b:url('https://example.com/o\\'neil static/css/a.png')}",
            ],
            '@import with single quotes' => [
                "@import 'a.css';",
                "@import 'https://example.com/o\\'neil static/css/a.css';",
            ],
        ];
    }

    /**
     * A compact deployment keeps inherited files in the ancestor package, so the image's URL
     * must come from the repository rather than from the stylesheet's directory.
     */
    public function testReferencedFileGetsItsOwnUrlFromTheRepository(): void
    {
        $static = 'https://example.com/static/version1/';
        $assetRepo = $this->createStub(Repository::class);
        $assetRepo->method('getUrl')->willReturnMap([
            ['css/critical.css', $static . 'frontend/Magento/luma/default/css/critical.css'],
            ['images/loader-2.gif', $static . 'base/Magento/base/default/images/loader-2.gif'],
        ]);
        $asset = $this->createStub(File::class);
        $asset->method('getContent')->willReturn('.load.indicator:before{background:url(../images/loader-2.gif)}');
        $assetRepo->method('createAsset')->willReturn($asset);

        $this->assertSame(
            '.load.indicator:before{background:url(' . $static . 'base/Magento/base/default/images/loader-2.gif)}',
            (new CriticalCss($assetRepo, 'css/critical.css'))->getCriticalCssData()
        );
    }

    /**
     * @param string $filePath
     * @param string $css
     * @param string $expected
     */
    #[DataProvider('fileIdDataProvider')]
    public function testReferencesAreLookedUpByFileId(string $filePath, string $css, string $expected): void
    {
        $assetRepo = $this->createStub(Repository::class);
        $assetRepo->method('getUrl')->willReturnCallback(
            fn (string $fileId): string => 'https://example.com/id/' . $fileId
        );
        $asset = $this->createStub(File::class);
        $asset->method('getContent')->willReturn($css);
        $assetRepo->method('createAsset')->willReturn($asset);

        $this->assertSame($expected, (new CriticalCss($assetRepo, $filePath))->getCriticalCssData());
    }

    /**
     * @return array
     */
    public static function fileIdDataProvider(): array
    {
        return [
            'theme file referencing a module file' => [
                'css/critical.css',
                '.a{b:url(../Magento_Ui/images/a.png)}',
                '.a{b:url(https://example.com/id/Magento_Ui::images/a.png)}',
            ],
            'module file referencing its own module' => [
                'Magento_Theme::css/critical.css',
                '.a{b:url(../images/a.png)}',
                '.a{b:url(https://example.com/id/Magento_Theme::images/a.png)}',
            ],
            'module file referencing a theme file' => [
                'Magento_Theme::css/critical.css',
                '.a{b:url(../../images/a.png)}',
                '.a{b:url(https://example.com/id/images/a.png)}',
            ],
            'reference above the package root is resolved against the stylesheet URL' => [
                'css/critical.css',
                '.a{b:url(../../a.png)}',
                '.a{b:url(https://example.com/a.png)}',
            ],
            'directory reference is resolved against the stylesheet URL' => [
                'css/critical.css',
                '.a{b:url(../images/)}',
                '.a{b:url(https://example.com/id/images/)}',
            ],
        ];
    }

    public function testMissingFileReturnsEmptyString(): void
    {
        $this->assetRepo->method('createAsset')->willThrowException(new NotFoundException());

        $this->assertSame('', $this->criticalCss->getCriticalCssData());
    }
}
