<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CacheInvalidate\Test\Unit\Model;

use Laminas\Http\Client\Adapter\Exception\RuntimeException;
use Laminas\Http\Client\Adapter\Socket;
use Laminas\Uri\UriFactory;
use Magento\CacheInvalidate\Model\SocketFactory;
use Magento\CacheInvalidate\Model\SoftPurge;
use Magento\Framework\Cache\InvalidateLogger;
use Magento\PageCache\Model\Cache\Server;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SoftPurgeTest extends TestCase
{
    private const CONFIRMED = "HTTP/1.1 200 Soft purged\r\nServer: Varnish\r\n\r\n";

    /**
     * @param array $responses Response of each server, null if it can't be reached
     * @param bool $expected
     */
    #[DataProvider('getResponses')]
    public function testEveryServerHasToConfirm(array $responses, bool $expected): void
    {
        $uris = [];
        foreach (array_keys($responses) as $index) {
            $uris[] = UriFactory::factory('')->setHost('varnish' . $index)->setPort(6081)->setScheme('http');
        }
        $server = $this->createStub(Server::class);
        $server->method('getUris')->willReturn($uris);
        $socket = $this->createMock(Socket::class);
        $current = null;
        $socket->expects($this->exactly(count($responses)))->method('connect')->willReturnCallback(
            function (string $host) use ($responses, &$current): void {
                $current = $responses[(int)substr($host, 7)];
                if ($current === null) {
                    throw new RuntimeException('Connection refused');
                }
            }
        );
        $socket->method('write')->willReturnCallback(
            function (string $method, $uri, string $version, array $headers): string {
                $this->assertSame('PURGE', $method);
                $this->assertSame(['X-Magento-Soft-Purge' => '1', 'Host' => $uri->getHost()], $headers);
                return '';
            }
        );
        $socket->method('read')->willReturnCallback(static function () use (&$current): string {
            return $current;
        });
        $socketFactory = $this->createStub(SocketFactory::class);
        $socketFactory->method('create')->willReturn($socket);
        $logger = $this->createMock(InvalidateLogger::class);
        $logger->expects($expected || !$responses ? $this->never() : $this->once())->method('warning');

        $this->assertSame($expected, (new SoftPurge($server, $socketFactory, $logger))->purge());
    }

    /**
     * @return array
     */
    public static function getResponses(): array
    {
        return [
            'one server' => [[self::CONFIRMED], true],
            'two servers' => [[self::CONFIRMED, self::CONFIRMED], true],
            'VCL without soft refresh' => [
                ["HTTP/1.1 400 X-Magento-Tags-Pattern or X-Pool header required\r\n\r\n"],
                false,
            ],
            'VCL that accepts any purge' => [["HTTP/1.1 200 Purged\r\n\r\n"], false],
            'confirmation only in the body' => [["HTTP/1.1 200 OK\r\n\r\nSoft purged\n"], false],
            'not allowed' => [["HTTP/1.1 405 Method not allowed\r\n\r\n"], false],
            'empty response' => [[''], false],
            'one server is down' => [[self::CONFIRMED, null], false],
            'the first server is down' => [[null, self::CONFIRMED], false],
            'no server' => [[], false],
        ];
    }
}
