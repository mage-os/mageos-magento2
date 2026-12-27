<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */

namespace Magento\CatalogSearch\Model\Search;

use Magento\Framework\Search\EngineResolverInterface;
use Magento\Framework\Data\Collection;
use Magento\Framework\Exception\RuntimeException;

/**
 * Search collection provider.
 */
class ItemCollectionProvider implements ItemCollectionProviderInterface
{
    /**
     * @var EngineResolverInterface
     */
    private $engineResolver;

    /**
     * @var array
     */
    private $factories;

    /**
     * ItemCollectionProvider constructor.
     * @param EngineResolverInterface $engineResolver
     * @param array $factories
     */
    public function __construct(
        EngineResolverInterface $engineResolver,
        array $factories
    ) {
        $this->engineResolver = $engineResolver;
        $this->factories = $factories;
    }

    /**
     * @inheritdoc
     */
    public function getCollection(): Collection
    {
        $engine = $this->engineResolver->getCurrentSearchEngine();
        $factory = $this->factories[$engine] ?? $this->factories['default']
            ?? throw new RuntimeException(__('No search collection factory is configured.'));
        // Existing extensions can supply a collection directly as the default.
        return $factory instanceof Collection ? $factory : $factory->create();
    }
}
