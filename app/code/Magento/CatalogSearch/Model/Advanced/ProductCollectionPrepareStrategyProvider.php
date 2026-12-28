<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */
namespace Magento\CatalogSearch\Model\Advanced;

use Magento\Framework\Search\EngineResolverInterface;
use Magento\Framework\Exception\RuntimeException;

/**
 * Strategy provider for preparing product collection.
 */
class ProductCollectionPrepareStrategyProvider
{
    /**
     * @var EngineResolverInterface
     */
    private $engineResolver;

    /**
     * @var array
     */
    private $strategies;

    /**
     * @param EngineResolverInterface $engineResolver
     * @param array $strategies
     */
    public function __construct(
        EngineResolverInterface $engineResolver,
        array $strategies
    ) {
        $this->engineResolver = $engineResolver;
        $this->strategies = $strategies;
    }

    /**
     * Get strategy provider for product collection prepare process.
     *
     * @return ProductCollectionPrepareStrategyInterface
     * @throws RuntimeException
     */
    public function getStrategy(): ProductCollectionPrepareStrategyInterface
    {
        $engine = $this->engineResolver->getCurrentSearchEngine();
        return $this->strategies[$engine] ?? $this->strategies['default']
            ?? throw new RuntimeException(__('Default product collection strategy not found'));
    }
}
