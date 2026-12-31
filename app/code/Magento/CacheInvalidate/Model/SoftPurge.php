<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CacheInvalidate\Model;

use Magento\Framework\Cache\InvalidateLogger;
use Magento\PageCache\Model\Cache\Server;
use Magento\PageCache\Model\Cache\SoftPurgeInterface;

/**
 * Ask Varnish to deliver the existing pages as outdated ones while it fetches new pages
 */
class SoftPurge implements SoftPurgeInterface
{
    private const HEADER = 'X-Magento-Soft-Purge';

    /**
     * Other VCL files may answer an unknown purge request with "200 Purged"
     */
    private const CONFIRMATION = '~^HTTP/\d(?:\.\d)? 200 Soft purged\r?\n~';

    /**
     * @param Server $cacheServer
     * @param SocketFactory $socketAdapterFactory
     * @param InvalidateLogger $logger
     */
    public function __construct(
        private readonly Server $cacheServer,
        private readonly SocketFactory $socketAdapterFactory,
        private readonly InvalidateLogger $logger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function purge(): bool
    {
        $socketAdapter = $this->socketAdapterFactory->create();
        $socketAdapter->setOptions(['timeout' => 10]);
        $servers = $this->cacheServer->getUris();
        $errors = [];
        foreach ($servers as $server) {
            try {
                $socketAdapter->connect($server->getHost(), $server->getPort());
                $socketAdapter->write('PURGE', $server, '1.1', [self::HEADER => '1', 'Host' => $server->getHost()]);
                $response = $socketAdapter->read();
                $socketAdapter->close();
                $error = preg_match(self::CONFIRMATION, $response) ? null : trim((string)strtok($response, "\n"));
            } catch (\Exception $e) {
                $error = $e->getMessage();
            }
            if ($error !== null) {
                $errors[] = $server->getHost() . ':' . $server->getPort() . ' answered: ' . $error;
            }
        }
        if ($errors) {
            $this->logger->warning(
                'The pages in Varnish were not refreshed. The VCL may have been generated without soft refresh. '
                    . implode(', ', $errors),
                []
            );
        }
        return $servers && !$errors;
    }
}
