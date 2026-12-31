<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\PageCache\Plugin;

use Magento\Framework\Stdlib\Cookie\CookieMetadata;
use Magento\Framework\Stdlib\Cookie\PublicCookieMetadata;
use Magento\Framework\Stdlib\Cookie\SensitiveCookieMetadata;
use Magento\Framework\Stdlib\CookieManagerInterface;

/**
 * Ignore cookies while a page is rebuilt. The response has been sent, so PHP would report an error for each of them.
 */
class SkipCookiesAfterResponse
{
    /** @var bool */
    private bool $skip = false;

    /**
     * Turn cookies off or on again
     *
     * @param bool $skip
     * @return void
     */
    public function setSkip(bool $skip): void
    {
        $this->skip = $skip;
    }

    /**
     * Skip a cookie that scripts can't read
     *
     * @param CookieManagerInterface $subject
     * @param callable $proceed
     * @param string $name
     * @param string $value
     * @param SensitiveCookieMetadata|null $metadata
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundSetSensitiveCookie(
        CookieManagerInterface $subject,
        callable $proceed,
        $name,
        $value,
        $metadata = null
    ): void {
        if (!$this->skip) {
            $proceed($name, $value, $metadata);
        }
    }

    /**
     * Skip a cookie that scripts can read
     *
     * @param CookieManagerInterface $subject
     * @param callable $proceed
     * @param string $name
     * @param string $value
     * @param PublicCookieMetadata|null $metadata
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundSetPublicCookie(
        CookieManagerInterface $subject,
        callable $proceed,
        $name,
        $value,
        $metadata = null
    ): void {
        if (!$this->skip) {
            $proceed($name, $value, $metadata);
        }
    }

    /**
     * Skip deleting a cookie
     *
     * @param CookieManagerInterface $subject
     * @param callable $proceed
     * @param string $name
     * @param CookieMetadata|null $metadata
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundDeleteCookie(
        CookieManagerInterface $subject,
        callable $proceed,
        $name,
        $metadata = null
    ): void {
        if (!$this->skip) {
            $proceed($name, $metadata);
        }
    }
}
