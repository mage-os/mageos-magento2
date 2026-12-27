<?php
/**
 * Copyright 2023 Adobe
 * All Rights Reserved.
 */
namespace Magento\Elasticsearch\ElasticAdapter\Model\Client;

use Magento\AdvancedSearch\Model\Client\ClientFactoryInterface;
use Magento\AdvancedSearch\Model\Client\ClientResolver;

/**
 * Proxy for client factories
 * @deprecated Elasticsearch is no longer supported by Adobe
 * @see this class will be responsible for ES only
 */
class ClientFactoryProxy implements ClientFactoryInterface
{
    /**
     * @var ClientResolver
     */
    private $clientResolver;

    /**
     * @var ClientFactoryInterface[]
     */
    private $clientFactories;

    /**
     * CategoryFieldsProviderProxy constructor.
     * @param ClientResolver $clientResolver
     * @param ClientFactoryInterface[] $clientFactories
     */
    public function __construct(
        ClientResolver $clientResolver,
        array $clientFactories
    ) {
        $this->clientResolver = $clientResolver;
        $this->clientFactories = $clientFactories;
    }

    /**
     * Get Client Factory
     *
     * @return ClientFactoryInterface
     */
    private function getClientFactory()
    {
        $engine = $this->clientResolver->getCurrentEngine();
        return $this->clientFactories[$engine]
            ?? throw new \LogicException('No client factory configured for search engine ' . $engine);
    }

    /**
     * @inheritdoc
     */
    public function create(array $options = [])
    {
        return $this->getClientFactory()->create($options);
    }
}
