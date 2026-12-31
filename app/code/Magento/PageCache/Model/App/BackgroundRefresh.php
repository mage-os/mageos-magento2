<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\PageCache\Model\App;

use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\PageCache\PageGenerations;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\Session\SessionManagerInterface;
use Magento\PageCache\Plugin\SkipCookiesAfterResponse;
use Psr\Log\LoggerInterface;

/**
 * Rebuild an outdated page after the visitor has received it.
 *
 * One process rebuilds a page, and only a few processes rebuild pages at the same time.
 */
class BackgroundRefresh
{
    private const LOCK_PREFIX = 'page_refresh_';

    /** @var string[] */
    private array $locks = [];

    /**
     * @param Kernel $kernel
     * @param PageGenerations $generations
     * @param HttpRequest $request
     * @param HttpResponse $response
     * @param HttpContext $httpContext
     * @param Registry $registry
     * @param LockManagerInterface $lockManager
     * @param SessionManagerInterface $session
     * @param SkipCookiesAfterResponse $cookies
     * @param LoggerInterface $logger
     * @param int $maxProcesses
     */
    public function __construct(
        private readonly Kernel $kernel,
        private readonly PageGenerations $generations,
        private readonly HttpRequest $request,
        private readonly HttpResponse $response,
        private readonly HttpContext $httpContext,
        private readonly Registry $registry,
        private readonly LockManagerInterface $lockManager,
        private readonly SessionManagerInterface $session,
        private readonly SkipCookiesAfterResponse $cookies,
        private readonly LoggerInterface $logger,
        private readonly int $maxProcesses = 4
    ) {
    }

    /**
     * Rebuild the page at the end of the request unless another process takes care of it.
     *
     * @param \Closure $render Runs the front controller for the current request
     * @return void
     */
    public function schedule(\Closure $render): void
    {
        $page = $this->kernel->getOutdatedIdentifier();
        if ($page === null || !$this->request->isGet() || !$this->generations->isSettled()) {
            return;
        }
        try {
            if (!$this->acquire($page)) {
                return;
            }
            if ($this->request->get(HttpResponse::COOKIE_VARY_STRING)) {
                // The page depends on the customer group or the currency. The session can't be opened later.
                $this->session->start();
                $this->session->writeClose();
            }
        } catch (\Throwable $e) {
            // The visitor gets the outdated page in any case.
            $this->release();
            $this->logger->warning('An outdated page was not rebuilt: ' . $e->getMessage(), ['exception' => $e]);
            return;
        }
        $this->runAfterResponse(fn () => $this->refresh($render));
    }

    /**
     * Render the page and replace the outdated one.
     *
     * @param \Closure $render
     * @return void
     */
    private function refresh(\Closure $render): void
    {
        $this->cookies->setSkip(true);
        try {
            // Another process may have replaced or deleted the page since it was read.
            if ($this->kernel->load() === false || $this->kernel->getOutdatedIdentifier() === null) {
                return;
            }
            $result = $render();
            $vary = $this->request->get(HttpResponse::COOKIE_VARY_STRING);
            if ($vary && $vary !== $this->httpContext->getVaryString()) {
                // The session has expired, so this would be the page of another customer group.
                return;
            }
            $response = $result instanceof HttpResponse ? $result : $this->response;
            if ($result instanceof ResultInterface) {
                $this->registry->register('use_page_cache_plugin', true, true);
                $result->renderResult($response);
            }
            if ($response->getHttpResponseCode() < 500) {
                // For example a redirect, or a page that can no longer be cached. The next visitor has to get that.
                $this->kernel->removeOutdated();
            }
        } catch (\Throwable $e) {
            $this->logger->warning('An outdated page was not rebuilt: ' . $e->getMessage(), ['exception' => $e]);
        } finally {
            $this->cookies->setSkip(false);
            $this->release();
        }
    }

    /**
     * Reserve the page and one of the available processes without waiting.
     *
     * @param string $page
     * @return bool
     */
    private function acquire(string $page): bool
    {
        if (!$this->lock(self::LOCK_PREFIX . $page)) {
            return false;
        }
        for ($process = 1; $process <= $this->maxProcesses; $process++) {
            if ($this->lock(self::LOCK_PREFIX . 'process_' . $process)) {
                return true;
            }
        }
        $this->release();
        return false;
    }

    /**
     * Take a lock and remember it.
     *
     * @param string $name
     * @return bool
     */
    private function lock(string $name): bool
    {
        if (!$this->lockManager->lock($name, 0)) {
            return false;
        }
        $this->locks[] = $name;
        return true;
    }

    /**
     * Release all locks of this process.
     *
     * @return void
     */
    private function release(): void
    {
        while ($name = array_pop($this->locks)) {
            $this->lockManager->unlock($name);
        }
    }

    /**
     * End the response for the visitor and continue with the callback.
     *
     * @param \Closure $callback
     * @return void
     */
    protected function runAfterResponse(\Closure $callback): void
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        register_shutdown_function(static function () use ($callback): void {
            // phpcs:ignore Magento2.Functions.DiscouragedFunction
            ignore_user_abort(true);
            fastcgi_finish_request();
            $callback();
        });
    }
}
