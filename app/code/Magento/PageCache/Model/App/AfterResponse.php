<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\PageCache\Model\App;

/**
 * Continue with other work after the client has received the response. Needs PHP-FPM.
 */
class AfterResponse
{
    /**
     * End the response and the session at the end of the request, then run the callback.
     *
     * @param \Closure $callback
     * @return void
     */
    public function run(\Closure $callback): void
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        register_shutdown_function(static function () use ($callback): void {
            // An open session would block the next request of the same user.
            // phpcs:ignore Magento2.Functions.DiscouragedFunction
            session_write_close();
            // phpcs:ignore Magento2.Functions.DiscouragedFunction
            ignore_user_abort(true);
            fastcgi_finish_request();
            $callback();
        });
    }

    /**
     * Wait without blocking anybody.
     *
     * @param int $seconds
     * @return void
     */
    public function wait(int $seconds): void
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        sleep($seconds);
    }
}
