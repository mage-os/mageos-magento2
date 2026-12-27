<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Sitemap\Model\Config\Backend;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\PageCache\Model\Cache\Type as PageCache;
use Magento\Robots\Block\Data as RobotsBlock;
use Magento\Sitemap\Block\Robots as SitemapBlock;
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
    DataFixtureBeforeTransaction(StoreFixture::class, ['store_group_id' => '$group2.id$'], 'sibling'),
]
class RobotsTest extends TestCase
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
     * A store can add its sitemap to every robots.txt on the same website.
     */
    public function testStoreOverrideAndFallbackPurgeSiblingStores(): void
    {
        $value = $this->createValue(ScopeInterface::SCOPE_STORES, $this->getStoreId('sibling'));
        $value->save();

        $this->assertFalse($this->isRobotsTxtCached('store2'));
        $this->assertTrue($this->isRobotsTxtCached('default'));
        $this->cacheRobotsTxt('store2');
        $this->storeManager->setCurrentStore(Store::DEFAULT_STORE_ID);
        $value->delete();

        $this->assertFalse($this->isRobotsTxtCached('store2'));
        $this->assertTrue($this->isRobotsTxtCached('default'));
    }

    /**
     * The default website's sitemap must not tag the robots.txt of a different website.
     */
    public function testDefaultStoreChangeKeepsOtherWebsiteCached(): void
    {
        $this->createValue(ScopeInterface::SCOPE_STORES, $this->getStoreId('default'))->save();

        $this->assertFalse($this->isRobotsTxtCached('default'));
        $this->assertTrue($this->isRobotsTxtCached('store2'));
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
     * @return Robots
     */
    private function createValue(string $scope, int $scopeId): Robots
    {
        $value = Bootstrap::getObjectManager()->create(
            Robots::class,
            [
                'data' => [
                    'path' => 'sitemap/search_engines/submission_robots',
                    'scope' => $scope,
                    'scope_id' => $scopeId,
                ],
            ]
        );
        $value->setValue('1');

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
        $tags = array_merge(
            Bootstrap::getObjectManager()->create(RobotsBlock::class)->getIdentities(),
            Bootstrap::getObjectManager()->create(SitemapBlock::class)->getIdentities()
        );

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
