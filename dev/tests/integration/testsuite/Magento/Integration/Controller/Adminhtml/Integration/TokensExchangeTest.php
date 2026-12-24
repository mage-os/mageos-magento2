<?php
/**
 * Copyright 2021 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Integration\Controller\Adminhtml\Integration;

use Laminas\Http\Client\Adapter\AdapterInterface;
use Laminas\Http\Client\Adapter\Test as HttpTestAdapter;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\HTTP\LaminasClient;
use Magento\Integration\Api\IntegrationServiceInterface;
use Magento\Integration\Api\OauthServiceInterface;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * Test for \Magento\Integration\Controller\Adminhtml\Integration\TokensExchange.
 *
 * @magentoAppArea adminhtml
 */
class TokensExchangeTest extends AbstractBackendController
{
    private const URL = 'backend/admin/integration/tokensExchange';

    /**
     * @var IntegrationServiceInterface
     */
    private $integrationService;

    /**
     * @var LaminasClient
     */
    private $httpClient;

    /**
     * @var AdapterInterface
     */
    private $originalHttpAdapter;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->integrationService = $this->_objectManager->get(IntegrationServiceInterface::class);

        // The OAuth service uses this shared client, so the endpoint of the integration is never called
        $endpoint = new HttpTestAdapter();
        $endpoint->setResponse("HTTP/1.1 200 OK\r\n\r\n");
        $this->httpClient = $this->_objectManager->get(LaminasClient::class);
        $this->originalHttpAdapter = $this->httpClient->getAdapter();
        $this->httpClient->setAdapter($endpoint);
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->httpClient->setAdapter($this->originalHttpAdapter);

        parent::tearDown();
    }

    /**
     * Activate integration
     *
     * @magentoDataFixture Magento/Integration/_files/integration_all_data.php
     *
     * @return void
     */
    public function testActivate()
    {
        $integration = $this->integrationService->findByName('Fixture Integration');

        $this->getRequest()->setMethod(HttpRequest::METHOD_GET);
        $this->getRequest()->setParams(['id' => $integration->getId()]);
        $this->dispatch(self::URL);

        $this->assertStringContainsString(
            'Please setup or sign in into your 3rd party account to complete setup of this integration.',
            $this->getResponse()->getBody()
        );
        $this->assertCredentialsPosted((int)$integration->getConsumerId());
    }

    /**
     * Check that the endpoint of the integration received the credentials of the consumer
     *
     * @param int $consumerId
     * @return void
     */
    private function assertCredentialsPosted(int $consumerId): void
    {
        $consumer = $this->_objectManager->get(OauthServiceInterface::class)->loadConsumer($consumerId);
        $request = (string)$this->httpClient->getLastRawRequest();
        $this->assertStringStartsWith('POST /endpoint HTTP/1.1', $request);

        parse_str(explode("\r\n\r\n", $request, 2)[1], $credentials);
        $this->assertSame($consumer->getKey(), $credentials['oauth_consumer_key'] ?? null);
        $this->assertSame($consumer->getSecret(), $credentials['oauth_consumer_secret'] ?? null);
        $this->assertNotEmpty($credentials['oauth_verifier'] ?? null);
    }
}
