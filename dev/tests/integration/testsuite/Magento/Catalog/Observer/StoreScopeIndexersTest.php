<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Observer;

use Magento\Catalog\Model\Indexer\StoreScopeIndexers;
use Magento\Catalog\Model\ResourceModel\CatalogCategoryAndProductResolverOnSingleStoreMode as Resolver;
use Magento\CatalogRule\Model\Indexer\Rule\RuleProductProcessor;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Indexer\IndexerInterface;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManager;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * The old observer constructor must honor indexers supplied by installed modules.
 */
class StoreScopeIndexersTest extends TestCase
{
    public function testOriginalConstructorInvalidatesPriceRules(): void
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('hasSingleStore')->willReturn(true);
        $stores->method('getDefaultStoreView')->willReturn($store);
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn(true);
        $registry = $this->createStub(IndexerRegistry::class);
        $indexer = $this->createStub(IndexerInterface::class);
        $rule = $this->createMock(IndexerInterface::class);
        $rule->expects(self::once())->method('invalidate');
        $registry->method('get')->willReturnCallback(
            static fn (string $id) => $id === RuleProductProcessor::INDEXER_ID ? $rule : $indexer
        );
        $observer = new MoveStoreLevelCatalogDataToWebsiteScopeOnSingleStoreMode(
            $registry,
            $config,
            $stores,
            $this->createStub(Resolver::class)
        );
        $event = new Event(['changed_paths' => [StoreManager::XML_PATH_SINGLE_STORE_MODE_ENABLED]]);
        $observer->execute(new Observer(['event' => $event]));
    }

    public function testNoPriceRulesWithoutProvider(): void
    {
        self::assertNotContains(RuleProductProcessor::INDEXER_ID, (new StoreScopeIndexers())->getIds());
    }
}
