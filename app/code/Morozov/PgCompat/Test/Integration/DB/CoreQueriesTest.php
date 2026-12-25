<?php
declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Integration\DB;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * One short check for each query of core that we had to change: it runs and gives the result it gives on MySQL.
 *
 * @magentoDbIsolation enabled
 * @magentoAppIsolation disabled
 */
class CoreQueriesTest extends TestCase
{
    /**
     * @var AdapterInterface
     */
    private AdapterInterface $connection;

    protected function setUp(): void
    {
        $this->connection = Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection();
    }

    /**
     * Queries that must be accepted by the database, whatever they return.
     */
    #[DataProvider('queries')]
    public function testQueryIsAccepted(\Closure $run): void
    {
        $this->assertIsArray($run(Bootstrap::getObjectManager()));
    }

    public static function queries(): array
    {
        $items = static fn ($collection) => $collection->getItems();
        return [
            'bulk operations sorted by status' => [static fn ($om) =>
                $om->create(\Magento\AsynchronousOperations\Model\BulkStatus::class)->getBulksByUser(1)],
            'expired admin users' => [static fn ($om) => $items(
                $om->create(\Magento\Security\Model\ResourceModel\UserExpiration\Collection::class)->addActiveExpiredUsersFilter()
            )],
            'products with their review summary' => [static function ($om) use ($items) {
                $products = $om->create(\Magento\Catalog\Model\ResourceModel\Product\Collection::class);
                $om->create(\Magento\Review\Model\ResourceModel\Review\Summary::class)
                    ->appendSummaryFieldsToCollection($products, 1, 'product');
                return $items($products);
            }],
            'products a bundle can offer' => [static fn ($om) => $items(
                $om->create(\Magento\Bundle\Model\ResourceModel\Selection\Collection::class)
                    ->setOptionIdsFilter([1])
                    ->addPriceFilter($om->create(\Magento\Catalog\Model\Product::class)->setPriceType(0), true)
            )],
            'products of a configurable one' => [static function ($om) {
                $variants = $om->create(\Magento\ConfigurableProductGraphQl\Model\Variant\Collection::class);
                $variants->addParentProduct($om->create(\Magento\Catalog\Model\Product::class)->setId(1)->setTypeId('configurable'));
                $context = $om->create(\Magento\GraphQl\Model\Query\Context::class, [
                    'userType' => null,
                    'userId' => null,
                    'extensionAttributes' => $om->get(\Magento\Framework\Api\ExtensionAttributesFactory::class)
                        ->create(\Magento\GraphQl\Model\Query\ContextInterface::class)
                        ->setStore($om->get(\Magento\Store\Model\StoreManagerInterface::class)->getStore()),
                ]);
                return $variants->getChildProductsByParentId(1, $context, ['name']);
            }],
            'categories with the number of products' => [static function ($om) use ($items) {
                $categories = $om->create(\Magento\Catalog\Model\ResourceModel\Category\Collection::class);
                $categories->setLoadProductCount(true);
                return $items($categories);
            }],
            'images of a product' => [static fn ($om) =>
                $om->create(\Magento\Catalog\Model\ResourceModel\Product\Gallery::class)->loadProductGalleryByAttributeId(
                    $om->create(\Magento\Catalog\Model\Product::class)->setId(1)->setStoreId(1),
                    90
                )],
            'a setting sorted by a column with a reserved name' => [static function ($om) use ($items) {
                $config = $om->create(\Magento\Config\Model\ResourceModel\Config\Data\Collection::class);
                $config->getSelect()->columns(['group' => 'path']);
                return $items($config->setOrder('group'));
            }],
        ];
    }

    public function testProductsComeInTheOrderOfTheSearch(): void
    {
        $ids = $this->products(3);
        $order = [$ids[1], $ids[2], $ids[0]];
        $products = $this->create(\Magento\Catalog\Model\ResourceModel\Product\Collection::class);
        $products->getSelect()->where('e.entity_id IN (?)', $order)
            ->order($products->getConnection()->getFieldSql('e.entity_id', $order));
        $this->assertEquals($order, $products->getColumnValues('entity_id'));
    }

    public function testValuesOfEveryTypeAreLoaded(): void
    {
        [$id] = $this->products(1);
        $values = ['name' => 'Shirt', 'price' => 12.5, 'status' => 1, 'description' => 'Long text', 'special_from_date' => '2026-01-02 00:00:00'];
        $eav = Bootstrap::getObjectManager()->get(\Magento\Eav\Model\Config::class);
        foreach ($values as $code => $value) {
            $attribute = $eav->getAttribute('catalog_product', $code);
            $this->connection->insert(
                $attribute->getBackendTable(),
                ['attribute_id' => $attribute->getId(), 'store_id' => 0, 'entity_id' => $id, 'value' => $value]
            );
        }
        $product = $this->create(\Magento\Catalog\Api\ProductRepositoryInterface::class)->getById($id);
        $listed = $this->create(\Magento\Catalog\Model\ResourceModel\Product\Collection::class)
            ->addIdFilter($id)->addAttributeToSelect('*')->setFlag('has_stock_status_filter', true)->getItemById($id);
        foreach ($values as $code => $value) {
            $this->assertEquals($value, $product->getData($code), "$code of a product");
            $this->assertEquals($value, $listed->getData($code), "$code in a list");
        }
    }

    public function testDisabledProductsAreFound(): void
    {
        $ids = $this->products(2);
        $status = Bootstrap::getObjectManager()->get(\Magento\Eav\Model\Config::class)->getAttribute('catalog_product', 'status');
        foreach ([1, 2] as $i => $value) {
            $this->connection->insert(
                $status->getBackendTable(),
                ['attribute_id' => $status->getId(), 'store_id' => 0, 'entity_id' => $ids[$i], 'value' => $value]
            );
        }
        $select = $this->connection->select()
            ->from([\Magento\Catalog\Model\ResourceModel\Product\BaseSelectProcessorInterface::PRODUCT_TABLE_ALIAS => 'catalog_product_entity'], ['entity_id'])
            ->where('child.entity_id IN (?)', $ids);
        $select = $this->create(\Magento\Catalog\Model\ResourceModel\Product\StatusBaseSelectProcessor::class)->process($select);
        $this->assertEquals([$ids[0]], $this->connection->fetchCol($select));
    }

    public function testAttributeOfANewProductHasNoOptions(): void
    {
        $source = $this->create(\Magento\Eav\Model\Entity\Attribute\Source\Table::class)
            ->setAttribute($this->create(\Magento\Catalog\Model\ResourceModel\Eav\Attribute::class));
        $this->assertSame([], $source->getAllOptions(false));
    }

    public function testAttributesWithOptionsAreListedOnce(): void
    {
        $select = Bootstrap::getObjectManager()->get(\Magento\Eav\Model\Config::class)->getAttribute('catalog_product', 'manufacturer');
        $this->connection->insertMultiple('eav_attribute_option', array_fill(0, 2, ['attribute_id' => $select->getId()]));
        $attributes = $this->create(\Magento\Catalog\Model\ResourceModel\Product\Attribute\Collection::class)
            ->addHasOptionsFilter()->addAttributeGrouping();
        $ids = $attributes->getColumnValues('attribute_id');
        $this->assertSame(count($ids), count(array_unique($ids)));
        $this->assertGreaterThan(0, $attributes->getItemById($select->getId())->getData('option_id'), 'other modules read it');
    }

    public function testEntityOfAnotherModuleWithStoreViewsIsLoaded(): void
    {
        [$id] = $this->products(1);
        $eav = Bootstrap::getObjectManager()->get(\Magento\Eav\Model\Config::class);
        foreach ([['name', 0, 'For all'], ['name', 1, 'For the store view'], ['status', 0, 2], ['price', 0, 12.5]] as [$code, $store, $value]) {
            $attribute = $eav->getAttribute('catalog_product', $code);
            $this->connection->insert(
                $attribute->getBackendTable(),
                ['attribute_id' => $attribute->getId(), 'store_id' => $store, 'entity_id' => $id, 'value' => $value]
            );
        }
        // Core loads products another way. This is what a module does that extends the class and keeps its load()
        $objects = Bootstrap::getObjectManager();
        $resource = new class(
            $objects->get(\Magento\Eav\Model\Entity\Context::class),
            $objects->get(\Magento\Store\Model\StoreManagerInterface::class),
            $objects->get(\Magento\Catalog\Model\Factory::class)
        ) extends \Magento\Catalog\Model\ResourceModel\AbstractResource {
            protected function _construct()
            {
                $this->setType('catalog_product');
            }
        };
        $product = $this->create(\Magento\Catalog\Model\Product::class)->setStoreId(1);
        $resource->load($product, $id);
        $this->assertSame('For the store view', $product->getData('name'), 'the value of the store view is read last');
        $this->assertEquals([2, 12.5], [$product->getData('status'), $product->getData('price')]);
    }

    public function testExpiredUsersCanBeFilteredByTheUser(): void
    {
        $users = $this->create(\Magento\Security\Model\ResourceModel\UserExpiration\Collection::class)
            ->addActiveExpiredUsersFilter()->addFieldToFilter('user.username', 'nobody');
        $this->assertSame([], $users->getAllIds());
    }

    public function testChangedAttributesOfAProductAreJoined(): void
    {
        $this->connection->createTemporaryTable(
            $this->connection->newTable('pgcompat_changes_cl')
                ->addColumn('version_id', 'integer', null, ['primary' => true, 'nullable' => false])
                ->addColumn('entity_id', 'integer')->addColumn('attribute_id', 'integer')->addColumn('store_id', 'integer')
        );
        $this->connection->insertMultiple('pgcompat_changes_cl', [
            ['version_id' => 1, 'entity_id' => 7, 'attribute_id' => 73, 'store_id' => 0],
            ['version_id' => 2, 'entity_id' => 7, 'attribute_id' => 77, 'store_id' => 0],
        ]);
        $select = $this->connection->select()
            ->from('pgcompat_changes_cl', ['entity_id', 'attribute_ids' => $this->connection->getGroupConcatSql('attribute_id'), 'store_id'])
            ->group(['entity_id', 'store_id']);
        $rows = $this->connection->fetchAll($select);
        $this->connection->dropTemporaryTable('pgcompat_changes_cl');
        $this->assertCount(1, $rows);
        $this->assertEqualsCanonicalizing(['73', '77'], explode(',', $rows[0]['attribute_ids']));
    }

    public function testCachedValueIsReplaced(): void
    {
        $cache = new \Magento\Framework\Cache\Backend\Database(
            ['adapter' => $this->connection, 'data_table' => 'cache', 'tags_table' => 'cache_tag', 'store_data' => true]
        );
        $this->assertTrue($cache->save('first', 'pgcompat', ['t']));
        $this->assertTrue($cache->save('second', 'pgcompat', ['t']));
        $this->assertSame('second', $cache->load('pgcompat'));
    }

    public function testOldImportRowsAreDeleted(): void
    {
        $this->connection->delete('importexport_importdata');
        $row = ['entity' => 'e', 'behavior' => 'append', 'data' => '[]'];
        $this->connection->insertMultiple('importexport_importdata', [
            $row + ['is_processed' => 1, 'updated_at' => gmdate('Y-m-d H:i:s')],
            $row + ['is_processed' => 0, 'updated_at' => gmdate('Y-m-d H:i:s', time() - 3 * 86400)],
            ['entity' => 'new'] + $row + ['is_processed' => 0, 'updated_at' => gmdate('Y-m-d H:i:s')],
        ]);
        $this->create(\Magento\ImportExport\Model\ResourceModel\Import\Data::class)->cleanProcessedBunches();
        $this->assertSame(['new'], $this->connection->fetchCol('SELECT entity FROM importexport_importdata'));
    }

    public function testAgeOfAnIntegrationIsANumber(): void
    {
        $this->connection->insert('oauth_consumer', ['name' => 'n', 'key' => str_repeat('k', 32), 'secret' => str_repeat('s', 32)]);
        $age = $this->create(\Magento\Integration\Model\ResourceModel\Oauth\Consumer::class)
            ->getTimeInSecondsSinceCreation((int) $this->connection->lastInsertId('oauth_consumer'));
        $this->assertGreaterThanOrEqual(0, (int) $age);
        $this->assertLessThan(60, (int) $age);
    }

    public function testLinksOfSeveralImagesAreDeleted(): void
    {
        $ids = [];
        foreach (['a', 'b', 'c'] as $name) {
            $this->connection->insert(
                'media_gallery_asset',
                ['path' => "pgcompat/$name.jpg", 'title' => $name, 'content_type' => 'image/jpeg', 'width' => 1, 'height' => 1, 'size' => 1]
            );
            $ids[] = $id = (int) $this->connection->lastInsertId('media_gallery_asset');
            $this->connection->insert('media_content_asset', ['asset_id' => $id, 'entity_type' => 'x', 'entity_id' => '1', 'field' => 'f']);
        }
        $this->create(\Magento\MediaContent\Model\DeleteContentAssetLinksByAssetIds::class)->execute([$ids[0], $ids[1]]);
        $this->assertEquals([$ids[2]], $this->connection->fetchCol("SELECT asset_id FROM media_content_asset WHERE entity_type = 'x'"));
    }

    public function testCouponIsNeverUsedLessThanZeroTimes(): void
    {
        $this->connection->insert('salesrule', ['name' => 'r', 'from_date' => '2026-01-01']);
        $this->connection->insert('salesrule_coupon', ['rule_id' => $this->connection->lastInsertId('salesrule'), 'code' => 'PGCOMPAT']);
        $coupon = (int) $this->connection->lastInsertId('salesrule_coupon');
        $this->connection->insert('customer_entity', ['email' => 'pgcompat@example.com', 'firstname' => 'a', 'lastname' => 'b']);
        $customer = (int) $this->connection->lastInsertId('customer_entity');
        $this->connection->insert('salesrule_coupon_usage', ['coupon_id' => $coupon, 'customer_id' => $customer, 'times_used' => 1]);
        $usage = $this->create(\Magento\SalesRule\Model\ResourceModel\Coupon\Usage::class);
        $usage->updateCustomerCouponTimesUsed($customer, $coupon, false);
        $usage->updateCustomerCouponTimesUsed($customer, $coupon, false);
        $this->assertEquals(0, $this->connection->fetchOne("SELECT times_used FROM salesrule_coupon_usage WHERE coupon_id = $coupon"));
    }

    #[DataProvider('sessionTables')]
    public function testStoredSessionsAreCleared(string $patch, string $table, array $row): void
    {
        $this->connection->insertMultiple($table, [['session_id' => 'a'] + $row, ['session_id' => 'b'] + $row]);
        $this->create($patch)->apply();
        $this->assertEquals(0, $this->connection->fetchOne("SELECT COUNT(*) FROM $table WHERE session_id IS NOT NULL"));
        $this->assertGreaterThanOrEqual(2, $this->connection->fetchOne("SELECT COUNT(*) FROM $table"));
    }

    public static function sessionTables(): array
    {
        return [
            'customers' => [\Magento\Customer\Setup\Patch\Data\SessionIDColumnCleanUp::class, 'customer_visitor', []],
            'admin' => [\Magento\Security\Setup\Patch\Data\SessionIDColumnCleanUp::class, 'admin_user_session', ['user_id' => 1, 'ip' => '::1']],
        ];
    }

    public function testSavedCardsWithoutATypeGetOne(): void
    {
        $row = ['payment_method_code' => 'm', 'gateway_token' => 't', 'details' => '{}'];
        $this->connection->insertMultiple('vault_payment_token', [
            $row + ['public_hash' => 'pgcompat-1', 'type' => ''],
            $row + ['public_hash' => 'pgcompat-2', 'type' => 'account'],
        ]);
        $this->create(\Magento\Vault\Setup\Patch\Data\SetCreditCardAsDefaultTokenType::class)->apply();
        $this->assertSame(
            ['card', 'account'],
            $this->connection->fetchCol("SELECT type FROM vault_payment_token WHERE public_hash LIKE 'pgcompat-%' ORDER BY public_hash")
        );
    }

    public function testRolesWithTheOldGalleryPermissionGetTheNewOnes(): void
    {
        $this->connection->insert('authorization_role', ['role_type' => 'G', 'role_name' => 'pgcompat']);
        $role = (int) $this->connection->lastInsertId('authorization_role');
        $this->connection->insert(
            'authorization_rule',
            ['role_id' => $role, 'resource_id' => 'Magento_Cms::media_gallery', 'permission' => 'allow']
        );
        $this->create(\Magento\MediaGalleryUi\Setup\Patch\Data\AddMediaGalleryPermissions::class)->apply();
        $this->assertGreaterThan(
            1,
            (int) $this->connection->fetchOne("SELECT COUNT(*) FROM authorization_rule WHERE role_id = $role")
        );
    }

    public function testBundleWithoutProductsIsNotSalable(): void
    {
        [$id] = $this->products(1);
        $this->assertFalse($this->create(\Magento\Bundle\Model\ResourceModel\Option\AreBundleOptionsSalable::class)->execute($id, 1));
    }

    public function testValuesOfDifferentTypesAreReadForTheSearch(): void
    {
        [$id] = $this->products(1);
        $eav = Bootstrap::getObjectManager()->get(\Magento\Eav\Model\Config::class);
        $types = [];
        $expected = [];
        foreach (['name' => 'Shirt', 'status' => 1, 'description' => 'Long text'] as $code => $value) {
            $attribute = $eav->getAttribute('catalog_product', $code);
            $types[$attribute->getBackendType()] = [$attribute->getId()];
            $expected[$attribute->getId()] = $value;
            $this->connection->insert(
                $attribute->getBackendTable(),
                ['attribute_id' => $attribute->getId(), 'store_id' => 0, 'entity_id' => $id, 'value' => $value]
            );
        }
        $values = $this->create(\Magento\CatalogSearch\Model\Indexer\Fulltext\Action\DataProvider::class)
            ->getProductAttributes(1, [$id], $types);
        $this->assertEquals($expected, $values[$id]);
    }

    /**
     * @magentoDbIsolation disabled
     */
    #[DataProvider('indexers')]
    public function testIndexIsBuilt(string $id): void
    {
        $indexer = $this->create(\Magento\Indexer\Model\Indexer::class)->load($id);
        $status = $indexer->getState()->getStatus();
        try {
            $indexer->reindexAll();
            $this->assertTrue($indexer->isValid());
        } finally {
            // A new store has all indexes invalid, and tests of core count on it: a customer saved while the grid
            // is valid is written to the grid at once, also when the test then sets the indexer on schedule.
            $indexer->getState()->setStatus($status)->save();
        }
    }

    public static function indexers(): array
    {
        $ids = [
            'catalog_category_product', 'catalog_product_category', 'catalog_product_price', 'catalog_product_attribute',
            'cataloginventory_stock', 'catalogrule_rule', 'catalogrule_product', 'customer_grid', 'design_config_grid',
        ];
        return array_combine($ids, array_map(static fn (string $id) => [$id], $ids));
    }

    /**
     * @magentoDbIsolation disabled
     */
    public function testNewIndexTableTakesThePlaceOfTheOldOne(): void
    {
        $swapper = $this->create(\Magento\CatalogRule\Model\Indexer\IndexerTableSwapper::class);
        $this->connection->insert($swapper->getWorkingTableName('catalogrule_group_website'), ['rule_id' => 9, 'customer_group_id' => 1, 'website_id' => 1]);
        try {
            $swapper->swapIndexTables(['catalogrule_group_website']);
            $this->assertEquals([9], $this->connection->fetchCol('SELECT rule_id FROM catalogrule_group_website'));
        } finally {
            $this->connection->delete('catalogrule_group_website');
        }
    }

    /**
     * Core compared the status with its label: "canceled" is "Canceled" on MySQL, which ignores case, and nowhere else.
     */
    public function testAverageOrderOfTheDashboardLeavesOutCanceledOrders(): void
    {
        foreach (['complete' => 100, 'canceled' => 0] as $status => $invoiced) {
            $this->connection->insert('sales_order', [
                'state' => $status,
                'status' => $status,
                'store_id' => 1,
                'increment_id' => "pgcompat-$status",
                'base_total_invoiced' => $invoiced,
                'base_to_global_rate' => 1,
            ]);
        }
        $orders = $this->create(\Magento\Reports\Model\ResourceModel\Order\Collection::class);
        $orders->addFieldToFilter('increment_id', ['like' => 'pgcompat-%']);
        $this->assertEquals(100, $orders->calculateSales()->getFirstItem()->getData('average'));
    }

    public function testShareOfRowsInAnEmptyTableIsNotAnError(): void
    {
        $share = 'SELECT COUNT(*) * 1.0 / NULLIF((SELECT COUNT(*) FROM catalogrule_product), 0) FROM catalogrule_product';
        $this->connection->delete('catalogrule_product');
        $this->assertNull($this->connection->fetchOne($share));
    }

    /**
     * @return int[]
     */
    private function products(int $count): array
    {
        $set = (int) Bootstrap::getObjectManager()->get(\Magento\Eav\Model\Config::class)
            ->getEntityType('catalog_product')->getDefaultAttributeSetId();
        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $this->connection->insert('catalog_product_entity', ['attribute_set_id' => $set, 'type_id' => 'simple', 'sku' => "pgcompat-$i"]);
            $ids[] = (int) $this->connection->lastInsertId('catalog_product_entity');
        }
        return $ids;
    }

    private function create(string $class): object
    {
        return Bootstrap::getObjectManager()->create($class);
    }
}
