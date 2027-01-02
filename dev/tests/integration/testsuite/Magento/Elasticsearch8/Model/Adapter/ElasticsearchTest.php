<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Elasticsearch8\Model\Adapter;

use Elastic\Elasticsearch\Exception\ServerResponseException;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Magento\Elasticsearch\Model\Adapter\Index\IndexNameResolver;
use Magento\Elasticsearch\SearchAdapter\ConnectionManager;
use Magento\Elasticsearch8\Model\Client\Elasticsearch as Client;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/**
 * Test the adapter with the real Elasticsearch client library and fake HTTP responses
 */
class ElasticsearchTest extends TestCase
{
    /**
     * @var string[]
     */
    private array $requests = [];

    /**
     * Test that a failed alias lookup doesn't make a product update start a new index
     *
     * @return void
     */
    public function testProductUpdateStopsWhenAliasLookupFails(): void
    {
        $adapter = $this->createAdapter(['/_alias/' => 503]);

        try {
            $adapter->deleteDocs([1 => 1], 1, 'product');
            $this->fail('The update continued with: ' . implode(', ', $this->requests));
        } catch (ServerResponseException $exception) {
            $this->assertSame(503, $exception->getCode());
            $this->assertCount(1, $this->requests, 'Nothing may be sent after the failed lookup.');
        }
    }

    /**
     * Test that a product update still creates the index when there is none
     *
     * @return void
     */
    public function testProductUpdateCreatesMissingIndex(): void
    {
        $this->createAdapter([])->deleteDocs([1 => 1], 1, 'product');

        $this->assertNotEmpty(preg_grep('#^PUT /\w+_product_1_v1$#', $this->requests));
    }

    /**
     * Create the adapter with a client that answers existence checks with 404 unless another status is given
     *
     * @param int[] $statuses HTTP status by beginning of the path
     * @return Elasticsearch
     */
    private function createAdapter(array $statuses): Elasticsearch
    {
        $handler = function (RequestInterface $request) use ($statuses): PromiseInterface {
            $path = $request->getUri()->getPath();
            $this->requests[] = $request->getMethod() . ' ' . $path;
            $status = $request->getMethod() === 'HEAD' ? 404 : 200;
            foreach ($statuses as $beginning => $value) {
                $status = str_starts_with($path, $beginning) ? $value : $status;
            }
            $headers = ['Content-Type' => 'application/json', 'X-Elastic-Product' => 'Elasticsearch'];

            return Create::promiseFor(new Response($status, $headers, '{}'));
        };
        $objectManager = Bootstrap::getObjectManager();
        $client = $objectManager->create(
            Client::class,
            ['options' => ['hostname' => 'localhost', 'httpClient' => new HttpClient(['handler' => $handler])]]
        );
        $connectionManager = $this->createStub(ConnectionManager::class);
        $connectionManager->method('getConnection')->willReturn($client);
        $indexNameResolver = $objectManager->create(
            IndexNameResolver::class,
            ['connectionManager' => $connectionManager]
        );

        return $objectManager->create(
            Elasticsearch::class,
            ['connectionManager' => $connectionManager, 'indexNameResolver' => $indexNameResolver]
        );
    }
}
