<?php
/**
 * Copyright 2019 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\Theme\Block\Html\Header;

use Magento\Framework\Exception\LocalizedException;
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
     * @param Repository $assetRepo
     * @param string $filePath
     */
    public function __construct(
        Repository $assetRepo,
        string $filePath = ''
    ) {
        $this->assetRepo = $assetRepo;
        $this->filePath = $filePath;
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
     * Rewrite relative url() and @import references against the stylesheet's own URL.
     *
     * The content is inlined into a <style> element, where a relative URL resolves against the
     * page's URL instead of the stylesheet's. Absolute, protocol-relative and root-relative URLs,
     * data: URIs and fragment references are left alone. Comments, strings and @namespace rules
     * are matched as a whole and returned unchanged, so a "url(" inside them is never rewritten.
     *
     * @param string $css
     * @param string $assetUrl
     * @return string
     */
    private function resolveRelativeUrls(string $css, string $assetUrl): string
    {
        // Possessive quantifiers keep long values such as base64 data: URIs within the PCRE stack.
        $double = '(?:[^"\\\\\r\n]++|\\\\.)*+';
        $single = '(?:[^\'\\\\\r\n]++|\\\\.)*+';
        $pattern = '~(?|(url\(\s*)(?|(")(' . $double . ')"|(\')(' . $single . ')\'|()([^\s"\'()\\\\]++)(?=\s*\)))'
            . '|(@import\s*)(?|(")(' . $double . ')"|(\')(' . $single . ')\'))'
            . '|/\*(?:[^*]++|\*(?!/))*+(?:\*/)?'
            . '|@namespace\b(?:[^;"\']++|"' . $double . '"?|\'' . $single . '\'?)*+'
            . '|"' . $double . '"?|\'' . $single . '\'?~is';

        $result = preg_replace_callback(
            $pattern,
            function (array $match) use ($assetUrl): string {
                $url = $match[3] ?? '';
                if ($url === '' || preg_match('#^(?:[a-z][a-z\d+.-]*:|/|\#)#i', $url)) {
                    return $match[0];
                }
                $quote = $match[2];
                $resolved = $this->resolveUrl($assetUrl, $url);
                if ($quote === '' && strpbrk($resolved, " \t\r\n\f\"'()\\") !== false) {
                    $quote = '"';
                }
                return $match[1] . $quote . $resolved . $quote;
            },
            $css
        );

        return $result ?? $css;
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
