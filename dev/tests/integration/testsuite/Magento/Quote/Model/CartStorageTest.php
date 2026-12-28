<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Quote\Model;

use Magento\CatalogInventory\Model\ResourceModel\Stock\Status;
use Magento\CatalogInventory\Model\ResourceModel\Stock\StatusFactory;
use Magento\Checkout\Model\ResourceModel\Cart;
use Magento\Framework\App\ResourceConnection;
use Magento\Quote\Test\Fixture\GuestCart;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Verify the legacy session factories and resource names with all providers installed.
 */
class CartStorageTest extends TestCase
{
    public function testFactories(): void
    {
        $manager = Bootstrap::getObjectManager();
        $quote = $manager->get(QuoteFactory::class)->create(['data' => ['entity_id' => 123]]);
        self::assertInstanceOf(Quote::class, $quote);
        self::assertSame(123, $quote->getId());
        self::assertInstanceOf(QuoteIdMask::class, $manager->get(QuoteIdMaskFactory::class)->create());
        self::assertInstanceOf(Status::class, $manager->get(StatusFactory::class)->create());
    }

    #[DataFixture(GuestCart::class, as: 'cart')]
    public function testFetchParentProductId(): void
    {
        $cartId = (int)DataFixtureStorageManager::getStorage()->get('cart')->getId();
        $resource = Bootstrap::getObjectManager()->get(Cart::class);
        $connection = $resource->getConnection();
        $items = $resource->getTable('quote_item');
        $connection->insert($items, ['quote_id' => $cartId, 'product_id' => 101, 'qty' => 2]);
        $parent = (int)$connection->lastInsertId($items);
        $connection->insert(
            $items,
            ['quote_id' => $cartId, 'product_id' => 102, 'qty' => 2, 'parent_item_id' => $parent]
        );

        $rows = array_column($resource->fetchItems($cartId), null, 'product_id');
        self::assertCount(2, $rows);
        self::assertNull($rows[101]['super_product_id']);
        self::assertSame(101, (int)$rows[102]['super_product_id']);
        self::assertSame(2.0, (float)$rows[102]['qty']);
    }

    public function testReadCartTables(): void
    {
        $manager = Bootstrap::getObjectManager();
        $resource = new Cart($manager->get(\Magento\Framework\Model\ResourceModel\Db\Context::class));
        self::assertSame($manager->get(ResourceConnection::class)->getTableName('quote'), $resource->getMainTable());
        self::assertSame(['items_qty' => 0, 'items_count' => 0], $resource->fetchItemsSummary(0));
        self::assertSame([], $resource->fetchItems(0));
    }
}
