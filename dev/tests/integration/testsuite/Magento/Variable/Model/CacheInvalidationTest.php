<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Variable\Model;

use Magento\Framework\App\Cache\Type\Block;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Cache;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Variable\Model\ResourceModel\Variable as VariableResource;
use PHPUnit\Framework\TestCase;

/**
 * Verify the effects of real commits on tagged entries.
 */
#[AppArea('adminhtml')]
#[Cache(Block::TYPE_IDENTIFIER, true)]
#[DbIsolation(false)]
class CacheInvalidationTest extends TestCase
{
    public function testOnlyCommittedChangesInvalidateTheAffectedScopes(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $resource = $objectManager->get(VariableResource::class);
        $cache = $objectManager->get(Block::class);
        $variable = $objectManager->create(Variable::class)->setCode('cache_test')->setName('Cache test');
        $storeId = (int)$objectManager->get(StoreManagerInterface::class)->getDefaultStoreView()->getId();

        try {
            $cache->save('missing', 'variable_missing', ['custom_var_missing']);
            $resource->save($variable->setHtmlValue('Default'));
            self::assertFalse($cache->load('variable_missing'));

            $tag = 'custom_var_' . $variable->getId();
            $cache->save('default', 'variable_default', [$tag, $tag . '_0']);
            $cache->save('store', 'variable_store', [$tag, $tag . '_' . $storeId]);
            $cache->save('missing', 'variable_missing', ['custom_var_missing']);
            $variable = $objectManager->create(Variable::class)->setStoreId($storeId)->loadByCode('cache_test');

            $resource->beginTransaction();
            try {
                $resource->save($variable->setHtmlValue('Rolled back'));
                self::assertSame('store', $cache->load('variable_store'));
            } finally {
                $resource->rollBack();
            }
            self::assertSame('store', $cache->load('variable_store'));

            $resource->save($variable->setHtmlValue('Override'));
            self::assertFalse($cache->load('variable_store'));
            self::assertSame('default', $cache->load('variable_default'));
            self::assertSame('missing', $cache->load('variable_missing'));

            $resource->save($variable->setCode('cache_test_renamed'));
            self::assertFalse($cache->load('variable_default'));
            self::assertFalse($cache->load('variable_missing'));

            $cache->save('renamed', 'variable_store', [$tag]);
            $resource->delete($variable);
            self::assertFalse($cache->load('variable_store'));
        } finally {
            if ($variable->getId() && !$variable->isDeleted()) {
                $resource->delete($variable);
            }
            $cache->remove('variable_store');
            $cache->remove('variable_missing');
            $cache->remove('variable_default');
        }
    }
}
