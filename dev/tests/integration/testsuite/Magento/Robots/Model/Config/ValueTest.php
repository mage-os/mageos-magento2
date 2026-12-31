<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Robots\Model\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\PageCache\Model\Cache\Type as PageCache;
use Magento\Robots\Block\Data as RobotsBlock;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Test\Fixture\Group as GroupFixture;
use Magento\Store\Test\Fixture\Store as StoreFixture;
use Magento\Store\Test\Fixture\Website as WebsiteFixture;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Cache;
use Magento\TestFramework\Fixture\DataFixtureBeforeTransaction;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Checks which cached robots.txt pages a change of the setting purges
 */
#[
    AppArea('adminhtml'),
    Cache(PageCache::TYPE_IDENTIFIER, true),
    DbIsolation(true),
    DataFixtureBeforeTransaction(WebsiteFixture::class, as: 'website2'),
    DataFixtureBeforeTransaction(GroupFixture::class, ['website_id' => '$website2.id$'], 'group2'),
    DataFixtureBeforeTransaction(StoreFixture::class, ['store_group_id' => '$group2.id$'], 'store2'),
]
class ValueTest extends TestCase
{
    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var PageCache
     */
    private $pageCache;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->storeManager = Bootstrap::getObjectManager()->get(StoreManagerInterface::class);
        $this->pageCache = Bootstrap::getObjectManager()->get(PageCache::class);

        $this->cacheRobotsTxt('default');
        $this->cacheRobotsTxt('store2');
        $this->storeManager->setCurrentStore(Store::DEFAULT_STORE_ID);
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        $this->pageCache->clean();
    }

    /**
     * Saving in the default scope changes the robots.txt of every store
     */
    public function testSaveInDefaultScopePurgesEveryStore(): void
    {
        $this->createValue(ScopeConfigInterface::SCOPE_TYPE_DEFAULT, 0)->save();

        $this->assertFalse($this->isRobotsTxtCached('default'));
        $this->assertFalse($this->isRobotsTxtCached('store2'));
    }

    /**
     * Saving for a website keeps the cached robots.txt of the other websites
     */
    public function testSaveInWebsiteScopePurgesOnlyItsStores(): void
    {
        $this->createValue(ScopeInterface::SCOPE_WEBSITES, $this->getWebsiteId())->save();

        $this->assertTrue($this->isRobotsTxtCached('default'));
        $this->assertFalse($this->isRobotsTxtCached('store2'));
    }

    /**
     * Going back to the default value changes robots.txt too
     */
    public function testDeletePurgesTheStoresOfTheScope(): void
    {
        $value = $this->createValue(ScopeInterface::SCOPE_WEBSITES, $this->getWebsiteId());
        $value->save();
        $this->assertNotEmpty($value->getId());
        $this->cacheRobotsTxt('store2');
        $this->storeManager->setCurrentStore(Store::DEFAULT_STORE_ID);

        $value->delete();

        $this->assertTrue($this->isRobotsTxtCached('default'));
        $this->assertFalse($this->isRobotsTxtCached('store2'));
    }

    /**
     * Create the backend model as the admin form does
     *
     * @param string $scope
     * @param int $scopeId
     * @return Value
     */
    private function createValue(string $scope, int $scopeId): Value
    {
        $value = Bootstrap::getObjectManager()->create(
            Value::class,
            [
                'data' => [
                    'path' => 'design/search_engine_robots/custom_instructions',
                    'scope' => $scope,
                    'scope_id' => $scopeId,
                ],
            ]
        );
        $value->setValue("User-agent: *\nDisallow: /test/");

        return $value;
    }

    /**
     * Put an entry into the page cache with the tags of the store's robots.txt
     *
     * @param string $store
     */
    private function cacheRobotsTxt(string $store): void
    {
        $this->storeManager->setCurrentStore($this->getStoreId($store));
        $tags = Bootstrap::getObjectManager()->create(RobotsBlock::class)->getIdentities();

        $this->pageCache->save('robots.txt', 'robots_txt_' . $store, $tags);
        $this->assertTrue($this->isRobotsTxtCached($store));
    }

    /**
     * Whether the page cache still has the store's robots.txt
     *
     * @param string $store
     * @return bool
     */
    private function isRobotsTxtCached(string $store): bool
    {
        return $this->pageCache->load('robots_txt_' . $store) !== false;
    }

    /**
     * Get the ID of the default store or of a store fixture
     *
     * @param string $store
     * @return int
     */
    private function getStoreId(string $store): int
    {
        return (int)($store === 'default'
            ? $this->storeManager->getStore($store)->getId()
            : DataFixtureStorageManager::getStorage()->get($store)->getId());
    }

    /**
     * Get the ID of the second website
     *
     * @return int
     */
    private function getWebsiteId(): int
    {
        return (int)DataFixtureStorageManager::getStorage()->get('website2')->getId();
    }
}
