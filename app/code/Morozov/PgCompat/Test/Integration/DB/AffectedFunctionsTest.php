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
 * For each difference in MysqlBehaviourTest and SqlDialectTest that broke a function of Magento: that one function,
 * with only the rows it reads. The rows are written directly, so a failure points at the function and not at the
 * saving of a product.
 *
 * @magentoDbIsolation enabled
 * @magentoAppIsolation disabled
 */
class AffectedFunctionsTest extends TestCase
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
     * lastInsertId() after several rows is the first id.
     */
    public function testEveryMessageReachesItsQueue(): void
    {
        $this->connection->insert('queue', ['name' => 'pgcompat']);
        $queue = $this->create(\Magento\MysqlMq\Model\ResourceModel\Queue::class);
        $ids = $queue->saveMessages('pgcompat.topic', ['one', 'two', 'three']);
        $queue->linkMessagesWithQueues($ids, ['pgcompat']);
        $this->assertSame(['one', 'two', 'three'], array_column($queue->getMessages('pgcompat'), 'body'));
    }

    /**
     * LEAST() with an empty value is empty.
     */
    #[DataProvider('parents')]
    public function testParentWithoutChildrenIsOutOfStock(string $type, string $indexer): void
    {
        $id = $this->product($type);
        $this->connection->insert(
            'cataloginventory_stock_item',
            ['product_id' => $id, 'stock_id' => 1, 'website_id' => 0, 'qty' => 0, 'is_in_stock' => 1]
        );
        $this->create($indexer)->setTypeId($type)->reindexEntity([$id]);
        $this->assertEquals(
            0,
            $this->connection->fetchOne("SELECT stock_status FROM cataloginventory_stock_status WHERE product_id = $id")
        );
    }

    public static function parents(): array
    {
        return [
            'grouped' => ['grouped', \Magento\GroupedProduct\Model\ResourceModel\Indexer\Stock\Grouped::class],
            'configurable' => [
                'configurable',
                \Magento\ConfigurableProduct\Model\ResourceModel\Indexer\Stock\Configurable::class,
            ],
            'bundle' => ['bundle', \Magento\Bundle\Model\ResourceModel\Indexer\Stock::class],
        ];
    }

    /**
     * A temporary table made from a select keeps one row for each key.
     */
    public function testTemporaryTableOfASelectHasOneRowPerKey(): void
    {
        $id = $this->product('simple');
        $select = $this->connection->select()
            ->from(['e' => 'catalog_product_entity'], ['entity_id'])
            ->join(['s' => 'store'], 's.store_id IN (0, 1)', [])
            ->where('e.entity_id = ?', $id);
        $this->assertCount(2, $this->connection->fetchCol($select));
        $tables = $this->create(\Magento\Framework\DB\TemporaryTableService::class);
        $name = $tables->createFromSelect($select, $this->connection, ['PRIMARY' => ['entity_id']]);
        try {
            $this->assertEquals([$id], $this->connection->fetchCol($this->connection->select()->from($name)));
        } finally {
            $tables->dropTable($name);
        }
    }

    /**
     * A list of more than a thousand ids.
     */
    public function testAttributeSetIsFoundForALongListOfProducts(): void
    {
        $id = $this->product('simple');
        $sets = $this->create(\Magento\Catalog\Model\Product\Attribute\AttributeSetFinder::class);
        $this->assertEquals([$this->attributeSet()], $sets->findAttributeSetIdsByProductIds(range($id - 1500, $id)));
        $this->assertSame([], $sets->findAttributeSetIdsByProductIds(range($id + 1, $id + 1500)));
    }

    /**
     * An empty number in one of several rows stays empty, also when the rows exist already.
     */
    public function testPriceWithoutAPercentageKeepsItEmpty(): void
    {
        $id = $this->product('simple');
        $row = ['entity_id' => $id, 'all_groups' => 1, 'customer_group_id' => 0, 'website_id' => 0];
        $rows = [
            $row + ['qty' => 2, 'value' => 9, 'percentage_value' => null],
            $row + ['qty' => 5, 'value' => 0, 'percentage_value' => 10],
        ];
        $prices = $this->create(\Magento\Catalog\Model\Product\Price\TierPricePersistence::class);
        $prices->replace($rows, [$id]);
        $rows[0]['value'] = 8;
        $prices->update($rows);
        $saved = array_column($prices->get([$id]), null, 'value');
        $this->assertCount(2, $saved);
        $this->assertNull($saved['8.000000']['percentage_value']);
        $this->assertEquals(10, $saved['0.000000']['percentage_value']);
    }

    /**
     * LEAST() of the price and of a special price that may be missing.
     *
     * @magentoDbIsolation disabled
     */
    public function testPriceIndexTakesTheLowerPrice(): void
    {
        $prices = ['plain' => ['price' => 10], 'special' => ['price' => 10, 'special_price' => 7]];
        $ids = [];
        try {
            foreach ($prices as $name => $values) {
                $ids[$name] = $id = $this->product('simple', $name);
                $this->connection->insert('catalog_product_website', ['product_id' => $id, 'website_id' => 1]);
                foreach ($values + ['status' => 1, 'tax_class_id' => 0] as $code => $value) {
                    $this->value($id, $code, $value);
                }
            }
            $this->create(\Magento\Catalog\Model\Indexer\Product\Price::class)->executeList(array_values($ids));
            $select = $this->connection->select()->from('catalog_product_index_price', ['entity_id', 'final_price'])
                ->where('entity_id IN (?)', $ids)->where('customer_group_id = 0');
            $this->assertEquals([$ids['plain'] => 10, $ids['special'] => 7], $this->connection->fetchPairs($select));
        } finally {
            $this->connection->delete('catalog_product_index_price', ['entity_id IN (?)' => $ids]);
            $this->connection->delete('catalog_product_entity', ['entity_id IN (?)' => $ids]);
        }
    }

    /**
     * A number inside a quoted text, and FIND_IN_SET() as a condition.
     */
    public function testDeletedOptionIsTakenFromTheProducts(): void
    {
        $type = (int) $this->connection->fetchOne("SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = 'catalog_product'");
        $this->connection->insert('eav_attribute', [
            'entity_type_id' => $type, 'attribute_code' => 'pgcompat', 'backend_type' => 'text', 'frontend_input' => 'multiselect',
            'frontend_label' => 'Options', 'source_model' => \Magento\Eav\Model\Entity\Attribute\Source\Table::class, 'is_user_defined' => 1,
        ]);
        $attribute = (int) $this->connection->lastInsertId('eav_attribute');
        $this->connection->insert('catalog_eav_attribute', ['attribute_id' => $attribute]);
        $options = [];
        foreach (['a', 'b', 'c'] as $name) {
            $this->connection->insert('eav_attribute_option', ['attribute_id' => $attribute]);
            $options[] = $id = (int) $this->connection->lastInsertId('eav_attribute_option');
            $this->connection->insert('eav_attribute_option_value', ['option_id' => $id, 'store_id' => 0, 'value' => $name]);
        }
        $this->connection->insert(
            'catalog_product_entity_text',
            ['attribute_id' => $attribute, 'store_id' => 0, 'entity_id' => $this->product('simple'), 'value' => implode(',', $options)]
        );
        $this->create(\Magento\Eav\Model\Entity\Attribute\OptionManagement::class)->delete($type, 'pgcompat', $options[1]);
        $this->assertSame(
            "$options[0],$options[2]",
            $this->connection->fetchOne("SELECT value FROM catalog_product_entity_text WHERE attribute_id = $attribute")
        );
    }

    /**
     * Two selected columns with one name, HAVING with a column that is not grouped.
     */
    public function testReportOfOrderedProductsIsSortedByQuantity(): void
    {
        $this->connection->insert('sales_order', ['state' => 'new', 'store_id' => 1]);
        $order = (int) $this->connection->lastInsertId('sales_order');
        foreach ([['few', 1], ['many', 2], ['many', 3]] as [$sku, $qty]) {
            $this->connection->insert(
                'sales_order_item',
                ['order_id' => $order, 'store_id' => 1, 'sku' => $sku, 'name' => $sku, 'qty_ordered' => $qty]
            );
        }
        $report = $this->create(\Magento\Reports\Model\ResourceModel\Product\Sold\Collection::class)
            ->addOrderedQty()->setOrder('ordered_qty');
        $report->getSelect()->where('order_items.order_id = ?', $order);
        $this->assertEquals(['many' => 5, 'few' => 1], array_column($report->getData(), 'ordered_qty', 'order_items_sku'));
        $this->assertSame('many', $report->getData()[0]['order_items_sku']);
    }

    /**
     * EXPLAIN with the column "rows".
     *
     * @magentoConfigFixture default/admin/grid/limit_total_number_of_products 1
     * @magentoConfigFixture default/admin/grid/records_limit 100
     */
    public function testProductGridCountsItsRows(): void
    {
        $this->product('simple');
        $grid = $this->create(\Magento\Catalog\Ui\DataProvider\Product\ProductCollection::class);
        $this->assertEquals($this->connection->fetchOne('SELECT COUNT(*) FROM catalog_product_entity'), $grid->getSize());
    }

    /**
     * GET_LOCK() and related functions.
     */
    public function testLockIsTakenAndReleased(): void
    {
        $installed = $this->createStub(\Magento\Framework\App\DeploymentConfig::class);
        $installed->method('isDbAvailable')->willReturn(true);
        $lock = new \Magento\Framework\Lock\Backend\Database(
            Bootstrap::getObjectManager()->get(ResourceConnection::class),
            $installed,
            'pgcompat'
        );
        $this->assertTrue($lock->lock('pgcompat', 0));
        $this->assertTrue($lock->isLocked('pgcompat'));
        $this->assertTrue($lock->unlock('pgcompat'));
        $this->assertFalse($lock->isLocked('pgcompat'));
    }

    /**
     * Comparisons ignore case, and spaces at the end of a SKU.
     */
    public function testProductIsFoundByItsSkuInAnotherCase(): void
    {
        $id = $this->product('simple');
        $products = $this->create(\Magento\Catalog\Model\ResourceModel\Product::class);
        foreach (['pgcompat-one', 'PGCOMPAT-One', 'pgcompat-one '] as $sku) {
            $this->assertEquals($id, $products->getIdBySku($sku), "'$sku'");
        }
    }

    public function testCustomerIsFoundByTheEmailInAnotherCase(): void
    {
        $id = $this->customer();
        $customer = $this->create(\Magento\Customer\Model\Customer::class)->setWebsiteId(1);
        $this->assertEquals($id, $customer->loadByEmail('PgCompat@Example.com')->getId());
    }

    public function testCouponIsFoundInAnotherCase(): void
    {
        $this->connection->insert('salesrule', ['name' => 'r', 'from_date' => '2026-01-01']);
        $this->connection->insert(
            'salesrule_coupon',
            ['rule_id' => $this->connection->lastInsertId('salesrule'), 'code' => 'PgCompat10']
        );
        $this->assertNotEmpty($this->create(\Magento\SalesRule\Model\Coupon::class)->loadByCode('PGCOMPAT10')->getId());
    }

    /**
     * Dates have whole seconds, or Magento cannot read them.
     */
    public function testNewTokenIsAccepted(): void
    {
        $type = \Magento\Authorization\Model\UserContextInterface::USER_TYPE_CUSTOMER;
        $id = $this->customer();
        $context = new \Magento\Integration\Model\CustomUserContext($id, $type);
        $token = $this->create(\Magento\Integration\Model\OpaqueToken\Issuer::class)
            ->create($context, $this->create(\Magento\Integration\Api\Data\UserTokenParametersInterface::class));
        $user = $this->create(\Magento\Integration\Model\OpaqueToken\Reader::class)->read($token);
        $this->assertSame($id, $user->getUserContext()->getUserId());
        $this->assertLessThan(3600 * 24, abs(time() - $user->getData()->getIssued()->getTimestamp()));
    }

    /**
     * An INSERT written by hand with a semicolon at its end, as the fixture of bulk operations does.
     */
    public function testIdOfARowInsertedBySqlThatEndsWithASemicolon(): void
    {
        $this->connection->query(
            'INSERT INTO ' . $this->connection->getTableName('cron_schedule')
            . " (job_code, status) VALUES (:code, :status);\n",
            ['code' => 'pgcompat_semicolon', 'status' => 'pending']
        );
        $id = (int) $this->connection->lastInsertId('cron_schedule');

        $this->assertGreaterThan(0, $id);
        $this->assertSame(
            'pgcompat_semicolon',
            $this->connection->fetchOne('SELECT job_code FROM cron_schedule WHERE schedule_id = ?', $id)
        );
    }

    /**
     * An UPDATE through a join.
     */
    public function testScheduledTaskIsStartedOnce(): void
    {
        $this->connection->insert('cron_schedule', ['job_code' => 'pgcompat', 'status' => 'pending']);
        $id = (int) $this->connection->lastInsertId('cron_schedule');
        $schedule = $this->create(\Magento\Cron\Model\ResourceModel\Schedule::class);
        $this->assertTrue($schedule->trySetJobStatusAtomic($id, 'running', 'pending'));
        $this->assertFalse($schedule->trySetJobStatusAtomic($id, 'running', 'pending'));
    }

    /**
     * SELECT * with GROUP BY.
     */
    public function testAttributesOfSalesRulesAreListed(): void
    {
        $this->assertIsArray($this->create(\Magento\SalesRule\Model\ResourceModel\Rule::class)->getActiveAttributes());
    }

    /**
     * Variables inside a query that number the rows of each period.
     */
    public function testReportGivesPlacesByViews(): void
    {
        $table = 'report_viewed_product_aggregated_daily';
        foreach (['less' => 3, 'more' => 9] as $sku => $views) {
            $ids[$sku] = $this->product('simple', $sku);
            $this->connection->insert(
                $table,
                ['period' => '2001-02-03', 'store_id' => 1, 'product_id' => $ids[$sku], 'product_name' => $sku, 'views_num' => $views]
            );
        }
        $monthly = 'report_viewed_product_aggregated_monthly';
        $this->create(\Magento\Reports\Model\ResourceModel\Helper::class)
            ->updateReportRatingPos($this->connection, 'month', 'views_num', $table, $monthly);
        $select = $this->connection->select()->from($monthly, ['product_id', 'rating_pos'])
            ->where('store_id = 1')->where('product_id IN (?)', $ids);
        $this->assertEquals([$ids['more'] => 1, $ids['less'] => 2], $this->connection->fetchPairs($select));
    }

    /**
     * SHOW VARIABLES.
     */
    public function testImportKnowsHowMuchTheDatabaseAccepts(): void
    {
        $this->assertGreaterThan(0, $this->create(\Magento\ImportExport\Model\ResourceModel\Helper::class)->getMaxDataSize());
    }

    /**
     * DELETE with a LIMIT.
     *
     * @magentoDbIsolation disabled
     */
    public function testOldChangesOfAnIndexAreCleared(): void
    {
        $changes = $this->create(\Magento\Framework\Mview\View\Changelog::class);
        $changes->setViewId('pgcompat')->create();
        try {
            $changes->addList([5, 6, 7]);
            $this->assertEquals(3, $changes->getVersion());
            $changes->clear(3);
            $this->assertEquals([7], $changes->getList(0, 3));
        } finally {
            $changes->drop();
        }
    }

    /**
     * MATCH ... AGAINST. A FULLTEXT index of MySQL sees only rows that are saved for good.
     *
     * @magentoDbIsolation disabled
     */
    public function testSynonymsOfAWordAreFound(): void
    {
        $this->connection->insert('search_synonyms', ['synonyms' => 'pgcompatone,pgcompattwo', 'store_id' => 0, 'website_id' => 0]);
        try {
            $found = $this->create(\Magento\Search\Model\SynonymReader::class)->loadByPhrase('pgcompattwo')->getData();
            $this->assertSame(['pgcompatone,pgcompattwo'], array_column($found, 'synonyms'));
        } finally {
            $this->connection->delete('search_synonyms', "synonyms LIKE 'pgcompat%'");
        }
    }

    /**
     * MATCH ... AGAINST over the columns of a FULLTEXT index, and LIKE '%...%'.
     *
     * @magentoDbIsolation disabled
     */
    public function testCustomerGridIsSearched(): void
    {
        foreach ([900001 => 'pgcompatanna', 900002 => 'pgcompatolha'] as $id => $name) {
            $this->connection->insert(
                'customer_grid_flat',
                ['entity_id' => $id, 'name' => $name, 'email' => "$name@pgcompat.example", 'website_id' => 1, 'group_id' => 1]
            );
        }
        try {
            $grid = fn () => $this->create(\Magento\Customer\Model\ResourceModel\Grid\Collection::class);
            $filter = $this->create(\Magento\Framework\Api\Filter::class)->setValue('pgcompatolha');
            $this->create(\Magento\Framework\View\Element\UiComponent\DataProvider\FulltextFilter::class)
                ->apply($found = $grid(), $filter);
            $this->assertEquals([900002], $found->getColumnValues('entity_id'), 'Search field');
            $found = $grid()->addFieldToFilter('email', ['like' => '%ANNA@pgcompat%']);
            $this->assertEquals([900001], $found->getColumnValues('entity_id'), 'Part of an email');
        } finally {
            $this->connection->delete('customer_grid_flat', 'entity_id > 900000');
        }
    }

    private function customer(): int
    {
        $this->connection->insert(
            'customer_entity',
            ['email' => 'pgcompat@example.com', 'website_id' => 1, 'store_id' => 1, 'group_id' => 1, 'firstname' => 'a', 'lastname' => 'b']
        );
        return (int) $this->connection->lastInsertId('customer_entity');
    }

    private function product(string $type, string $sku = 'one'): int
    {
        $this->connection->insert(
            'catalog_product_entity',
            ['attribute_set_id' => $this->attributeSet(), 'type_id' => $type, 'sku' => "pgcompat-$sku"]
        );
        return (int) $this->connection->lastInsertId('catalog_product_entity');
    }

    private function value(int $productId, string $code, mixed $value): void
    {
        $attribute = Bootstrap::getObjectManager()->get(\Magento\Eav\Model\Config::class)
            ->getAttribute('catalog_product', $code);
        $this->connection->insert(
            $attribute->getBackendTable(),
            ['attribute_id' => $attribute->getId(), 'store_id' => 0, 'entity_id' => $productId, 'value' => $value]
        );
    }

    private function attributeSet(): int
    {
        return (int) Bootstrap::getObjectManager()->get(\Magento\Eav\Model\Config::class)
            ->getEntityType('catalog_product')->getDefaultAttributeSetId();
    }

    private function create(string $class): object
    {
        return Bootstrap::getObjectManager()->create($class);
    }
}
