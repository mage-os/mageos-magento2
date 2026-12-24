<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\HTTP\AsyncClient;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Magento\Framework\ObjectManagerInterface;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Test the time limits that the asynchronous client gets from app/etc/di.xml.
 */
#[AppIsolation(true)]
class GuzzleAsyncClientTest extends TestCase
{
    private const CLIENT = 'Magento\Framework\HTTP\AsyncClient\GuzzleClient';

    /**
     * @var ObjectManagerInterface
     */
    private ObjectManagerInterface $objectManager;

    /**
     * @var MockHandler
     */
    private MockHandler $handler;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $this->handler = new MockHandler([new GuzzleResponse(200, [], 'OK')]);
        $this->objectManager->addSharedInstance($this->handler, MockHandler::class);
    }

    /**
     * Requests have a limit for the connection and for the whole transfer by default.
     */
    public function testRequestsAreLimitedByDefault(): void
    {
        // A child type keeps the limits and only adds the handler
        $this->objectManager->configure([
            'GuzzleClientWithMockHandler' => [
                'type' => self::CLIENT,
                'arguments' => ['config' => ['handler' => ['instance' => MockHandler::class]]],
            ],
        ]);
        $client = $this->objectManager->create(
            GuzzleAsyncClient::class,
            ['client' => $this->objectManager->create('GuzzleClientWithMockHandler')]
        );

        $this->assertSame('OK', $this->sendRequest($client));
        $this->assertEquals(10, $this->handler->getLastOptions()['connect_timeout']);
        $this->assertEquals(30, $this->handler->getLastOptions()['timeout']);
    }

    /**
     * The client uses the limits of the virtual type, so that modules can change them.
     */
    public function testLimitsCanBeChanged(): void
    {
        $this->objectManager->configure([
            self::CLIENT => [
                'arguments' => [
                    'config' => [
                        'handler' => ['instance' => MockHandler::class],
                        'connect_timeout' => 2,
                        'timeout' => 5,
                    ],
                ],
            ],
        ]);

        $this->assertSame('OK', $this->sendRequest($this->objectManager->create(GuzzleAsyncClient::class)));
        $this->assertEquals(2, $this->handler->getLastOptions()['connect_timeout']);
        $this->assertEquals(5, $this->handler->getLastOptions()['timeout']);
    }

    /**
     * Send a request that only the mock handler answers.
     *
     * @param GuzzleAsyncClient $client
     * @return string
     */
    private function sendRequest(GuzzleAsyncClient $client): string
    {
        return $client->request(new Request('http://127.0.0.1:1/', Request::METHOD_GET, [], null))->get()->getBody();
    }
}
