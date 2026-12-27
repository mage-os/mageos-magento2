<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Variable\Model;

use Magento\Config\Model\Config;
use Magento\Config\Model\ResourceModel\Config\Data;
use Magento\Framework\App\Cache\Type\Block;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Cache;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Variable\Model\Variable\CacheTagCollector;
use PHPUnit\Framework\TestCase;

/**
 * Test real section saves and outer transactions without clearing unrelated CMS entries.
 */
#[AppArea('adminhtml')]
#[AppIsolation(true)]
#[Cache(Block::TYPE_IDENTIFIER, true)]
#[DbIsolation(false)]
class ConfigInvalidationTest extends TestCase
{
    private const PATH = 'trans_email/ident_sales/name';

    public function testStoreOverrideAndInheritanceAfterCommit(): void
    {
        $om = Bootstrap::getObjectManager();
        $deployment = $om->create(DeploymentConfig::class, [
            'overrideData' => ['cache' => ['cms_config_tags' => true]]
        ]);
        $collector = new CacheTagCollector($deployment);
        $om->addSharedInstance($collector, CacheTagCollector::class);
        $store = $om->get(StoreManagerInterface::class)->getDefaultStoreView();
        $storeId = (int)$store->getId();
        $tag = $collector->getConfigTag(self::PATH, $storeId);
        $otherTag = $collector->getConfigTag('trans_email/ident_support/name', $storeId);
        $cache = $om->get('configured_block_cache');
        $resource = $om->get(Data::class);
        $config = $om->get(ReinitableConfigInterface::class);
        $writer = $om->get(WriterInterface::class);
        $connection = $resource->getConnection();
        $previous = $connection->fetchOne(
            $connection->select()->from($resource->getMainTable(), 'value')
                ->where('path = ?', self::PATH)
                ->where('scope = ?', ScopeInterface::SCOPE_STORES)
                ->where('scope_id = ?', $storeId)
        );
        try {
            $cache->save('old', 'cms_config_sender', [$tag]);
            $cache->save('other', 'cms_config_other', [$otherTag]);
            $resource->beginTransaction();
            try {
                $this->save(['value' => '1']);
                self::assertSame('old', $cache->load('cms_config_sender'));
            } finally {
                $resource->rollBack();
                $config->reinit();
            }
            self::assertSame('old', $cache->load('cms_config_sender'));

            $this->save(['value' => '1']);
            self::assertFalse($cache->load('cms_config_sender'));
            $cache->save('new', 'cms_config_sender', [$tag]);
            $this->save(['value' => '1']);
            self::assertSame('new', $cache->load('cms_config_sender'));

            $resource->beginTransaction();
            try {
                $this->save(['value' => '01']);
                self::assertSame('new', $cache->load('cms_config_sender'));
                $resource->commit();
            } finally {
                if ($connection->getTransactionLevel() > 0) {
                    $resource->rollBack();
                }
            }
            self::assertFalse($cache->load('cms_config_sender'));
            $cache->save('override', 'cms_config_sender', [$tag]);
            $this->save(['inherit' => '1', 'value' => '01']);
            self::assertFalse($cache->load('cms_config_sender'));
            self::assertSame('other', $cache->load('cms_config_other'));
        } finally {
            if ($previous === false) {
                $writer->delete(self::PATH, ScopeInterface::SCOPE_STORES, $storeId);
            } else {
                $writer->save(self::PATH, $previous, ScopeInterface::SCOPE_STORES, $storeId);
            }
            $config->reinit();
            $cache->remove('cms_config_sender');
            $cache->remove('cms_config_other');
        }
    }

    private function save(array $field): void
    {
        $om = Bootstrap::getObjectManager();
        $om->create(Config::class)
            ->setSection('trans_email')
            ->setStore($om->get(StoreManagerInterface::class)->getDefaultStoreView()->getCode())
            ->setGroups(['ident_sales' => ['fields' => ['name' => $field]]])
            ->save();
    }
}
