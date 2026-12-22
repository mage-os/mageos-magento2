<?php
/**
 * Copyright 2019 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\Theme\Block\Html\Header;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Asset\Repository;
use Magento\Framework\View\Asset\File\NotFoundException;

/**
 * This ViewModel will add inline critical css in case dev/css/use_css_critical_path is enabled.
 */
class CriticalCss implements ArgumentInterface
{
    /**
     * @var Repository
     */
    private $assetRepo;

    /**
     * @var $filePath
     */
    private $filePath;

    /**
     * @var ModuleListInterface
     */
    private $moduleList;

    /**
     * @param Repository $assetRepo
     * @param string $filePath
     * @param ModuleListInterface|null $moduleList
     */
    public function __construct(
        Repository $assetRepo,
        string $filePath = '',
        ?ModuleListInterface $moduleList = null
    ) {
        $this->assetRepo = $assetRepo;
        $this->filePath = $filePath;
        $this->moduleList = $moduleList ?? ObjectManager::getInstance()->get(ModuleListInterface::class);
    }

    /**
     * Returns critical css data as string.
     *
     * @return bool|string
     */
    public function getCriticalCssData()
    {
        try {
            $asset = $this->assetRepo->createAsset($this->filePath, ['_secure' => 'false']);
            $content = $asset->getContent();
            if (is_string($content) && preg_match('/url\(|@import/i', $content) === 1) {
                $content = $this->resolveRelativeUrls($content, $this->assetRepo->getUrl($this->filePath));
            }
        } catch (LocalizedException | NotFoundException $e) {
            $content = '';
        }

        return $content;
    }

    /**
     * Rewrite relative url() and @import references to absolute static URLs.
     *
     * The content is inlined into a <style> element, where a relative URL resolves against the
     * page's URL instead of the stylesheet's. Absolute, protocol-relative and root-relative URLs,
     * data: URIs and fragment references are left alone. Comments, strings, escaped characters
     * with the identifier they belong to and @namespace rules are matched as a whole and returned
     * unchanged, so a "url(" or a quote inside them is never taken for a reference.
     *
     * @param string $css
     * @param string $assetUrl
     * @return string
     */
    private function resolveRelativeUrls(string $css, string $assetUrl): string
    {
        // Possessive quantifiers keep long values such as base64 data: URIs within the PCRE stack.
        // A backslash before a newline continues a string; elsewhere it does not start an escape.
        $double = '(?:[^"\\\\\r\n\f]++|\\\\(?:\r\n|.))*+';
        $single = '(?:[^\'\\\\\r\n\f]++|\\\\(?:\r\n|.))*+';
        $escape = '\\\\(?:[\da-f]{1,6}(?:\r\n|[ \t\r\n\f])?|[^\r\n\f])';
        $identChar = '[a-z\d_\x80-\xff-]';
        $unquoted = '(?:[^\s"\'()\\\\]++|' . $escape . ')++';
        $comment = '/\*(?:[^*]++|\*(?!/))*+';
        // "url(" only starts a url() when it is not the end of a longer identifier such as "myurl(".
        $pattern = '~(?|(?<!' . $identChar . ')(url\(\s*)'
            . '(?|(")(' . $double . ')"|(\')(' . $single . ')\'|()(' . $unquoted . ')(?=\s*\)))'
            . '|(@import(?:\s++|' . $comment . '\*/)*+)(?|(")(' . $double . ')"|(\')(' . $single . ')\'))'
            . '|' . $comment . '(?:\*/)?'
            . '|@namespace\b(?:[^;"\'/]++|' . $comment . '(?:\*/)?|/|"' . $double . '"?|\'' . $single . '\'?)*+'
            . '|"' . $double . '"?|\'' . $single . '\'?'
            . '|' . $escape . $identChar . '*+~is';

        $result = preg_replace_callback(
            $pattern,
            function (array $match) use ($assetUrl): string {
                // The URL parser ignores leading and trailing spaces and control characters.
                $url = trim($this->decodeCssEscapes($match[3] ?? ''), "\x00..\x20");
                if ($url === '' || preg_match('#^(?:[a-z][a-z\d+.-]*:|[/\\\\]|\#)#i', $url)) {
                    return $match[0];
                }
                $quote = $match[2];
                $resolved = $this->resolveReference($url, $assetUrl);
                if ($quote === '' && preg_match('/[\x00-\x20"\'()\\\\\x7f]/', $resolved)) {
                    $quote = '"';
                }
                if ($quote !== '') {
                    $resolved = strtr(
                        $resolved,
                        ['\\' => '\\\\', $quote => '\\' . $quote, "\n" => '\\a ', "\r" => '\\d ', "\f" => '\\c ']
                    );
                }
                return $match[1] . $quote . $resolved . $quote;
            },
            $css
        );

        return $result ?? $css;
    }

    /**
     * Replace CSS escape sequences in a url() or string value with the characters they stand for.
     *
     * @param string $value
     * @return string
     */
    private function decodeCssEscapes(string $value): string
    {
        if (strpos($value, '\\') === false) {
            return $value;
        }

        return preg_replace_callback(
            '/\\\\(?:([\da-f]{1,6})(?:\r\n|[ \t\r\n\f])?|(\r\n|[\r\n\f])|(.))/is',
            function (array $match): string {
                if (isset($match[3])) {
                    return $match[3];
                }
                if ($match[1] === '') {
                    return '';
                }
                $codePoint = hexdec($match[1]);
                if ($codePoint === 0 || $codePoint > 0x10FFFF || ($codePoint >= 0xD800 && $codePoint <= 0xDFFF)) {
                    $codePoint = 0xFFFD;
                }
                return mb_chr($codePoint, 'UTF-8');
            },
            $value
        ) ?? $value;
    }

    /**
     * Resolve a relative reference to the static URL of the file it points to.
     *
     * The referenced file's URL comes from the asset repository, so a file that a compact
     * deployment keeps in an ancestor package gets that package's URL. A reference that does not
     * name a file within the static package is resolved against the stylesheet's URL instead.
     * A percent-encoded path is looked up decoded, and the file's URL is encoded again.
     *
     * @param string $url
     * @param string $assetUrl
     * @return string
     */
    private function resolveReference(string $url, string $assetUrl): string
    {
        $pathLength = strcspn($url, '?#');
        $path = substr($url, 0, $pathLength);
        $fileId = $pathLength > 0 ? $this->getReferencedFileId($path) : null;
        if ($fileId === null) {
            return $this->resolveUrl($assetUrl, $url);
        }
        try {
            $fileUrl = $this->assetRepo->getUrl($fileId);
            if (strpos($path, '%') !== false) {
                $filePath = Repository::extractModule($fileId)[1];
                if (!str_ends_with($fileUrl, '/' . $filePath)) {
                    return $this->resolveUrl($assetUrl, $url);
                }
                $fileUrl = substr($fileUrl, 0, -strlen($filePath))
                    . implode('/', array_map('rawurlencode', explode('/', $filePath)));
            }
            return $fileUrl . substr($url, $pathLength);
        } catch (LocalizedException $e) {
            return $this->resolveUrl($assetUrl, $url);
        }
    }

    /**
     * Get the file ID of a path relative to the critical CSS file, or null if it names no file.
     *
     * @param string $path
     * @return string|null
     */
    private function getReferencedFileId(string $path): ?string
    {
        $separator = Repository::FILE_ID_SEPARATOR;
        if (strpos($path, $separator) !== false) {
            return null;
        }
        [$module, $stylesheetPath] = Repository::extractModule($this->filePath);
        $segments = explode('/', $stylesheetPath);
        array_pop($segments);
        if ($module !== '') {
            array_unshift($segments, $module);
        }

        $pathSegments = explode('/', $path);
        foreach ($pathSegments as $index => $segment) {
            // Like the URL parser, treat %2e%2e as "..". A decoded separator would name another file.
            // phpcs:ignore Magento2.Functions.DiscouragedFunction
            $pathSegments[$index] = rawurldecode($segment);
            if (strpbrk($pathSegments[$index], "/\\\0") !== false
                || strpos($pathSegments[$index], $separator) !== false
            ) {
                return null;
            }
        }
        if (in_array(end($pathSegments), ['', '.', '..'], true)) {
            return null;
        }
        foreach ($pathSegments as $segment) {
            if ($segment === '..') {
                if (!$segments) {
                    return null;
                }
                array_pop($segments);
            } elseif ($segment !== '.') {
                $segments[] = $segment;
            }
        }

        // Module files are deployed to a directory named after the module, see StaticResource::parsePath().
        if (count($segments) > 1 && $this->moduleList->has($segments[0])) {
            return array_shift($segments) . $separator . implode('/', $segments);
        }

        return implode('/', $segments);
    }

    /**
     * Resolve a relative URL reference against a base URL.
     *
     * "." and ".." segments are collapsed, and ".." never climbs above the root of the path.
     * A query string or fragment on the reference is kept unchanged; a query-only reference
     * keeps the base URL's path.
     *
     * @param string $baseUrl
     * @param string $relativeUrl
     * @return string
     */
    private function resolveUrl(string $baseUrl, string $relativeUrl): string
    {
        $baseUrl = substr($baseUrl, 0, strcspn($baseUrl, '?#'));
        $origin = preg_match('#^(?:[a-z][a-z\d+.-]*:)?//[^/]*#i', $baseUrl, $match) ? $match[0] : '';
        $path = array_slice(explode('/', substr($baseUrl, strlen($origin))), 0, -1) ?: [''];

        $pathLength = strcspn($relativeUrl, '?#');
        if ($pathLength === 0) {
            return $baseUrl . $relativeUrl;
        }
        $segments = explode('/', substr($relativeUrl, 0, $pathLength));
        foreach ($segments as $segment) {
            if ($segment === '..') {
                if (count($path) > 1) {
                    array_pop($path);
                }
            } elseif ($segment !== '.') {
                $path[] = $segment;
            }
        }
        if (in_array(end($segments), ['.', '..'], true)) {
            $path[] = '';
        }

        return $origin . implode('/', $path) . substr($relativeUrl, $pathLength);
    }
}
