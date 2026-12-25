<?php

/**
 * Exercises catalog, indexers, sorting and checkout on an installed store.
 *
 * Usage: php app/code/Morozov/PgCompat/Test/Smoke/storefront.php (run it on a disposable database)
 */

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

use Magento\Framework\App\Bootstrap;

require dirname(__DIR__, 6) . '/app/bootstrap.php';

$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(\Magento\Framework\App\State::class)->setAreaCode('adminhtml');
$om->get(\Magento\Framework\Registry::class)->register('isSecureArea', true);
$connection = $om->get(\Magento\Framework\App\ResourceConnection::class)->getConnection();
$check = static function (string $name, bool $ok, string $detail = ''): void {
    $line = $name . ($detail === '' ? '' : ' (' . $detail . ')');
    if (!$ok) {
        throw new \RuntimeException('FAIL ' . $line);
    }
    fwrite(STDOUT, 'ok   ' . $line . PHP_EOL);
};
fwrite(STDOUT, 'Adapter: ' . get_parent_class($connection) . PHP_EOL);

$suffix = bin2hex(random_bytes(3));
$category = $om->create(\Magento\Catalog\Model\Category::class);
$category->setName('Smoke ' . $suffix)->setIsActive(true)->setParentId(2)->setStoreId(0)
    ->setPath('1/2')->setAttributeSetId($category->getDefaultAttributeSetId());
$om->get(\Magento\Catalog\Model\ResourceModel\Category::class)->save($category);

$products = $om->get(\Magento\Catalog\Api\ProductRepositoryInterface::class);
foreach (['a' => 30, 'b' => 10.55, 'c' => 20] as $code => $price) {
    $product = $om->create(\Magento\Catalog\Model\Product::class);
    $product->setTypeId('simple')->setAttributeSetId(4)->setName("Smoke $code $suffix")->setSku("smoke-$code-$suffix")
        ->setPrice($price)->setWeight(1)->setVisibility(4)->setStatus(1)->setWebsiteIds([1])
        ->setCategoryIds([$category->getId()])
        ->setStockData(['qty' => 100, 'is_in_stock' => 1, 'manage_stock' => 1]);
    $products->save($product);
}
$check('save category and products', true);

$product = $products->get("smoke-c-$suffix", true, 0, true);
$product->setSpecialPrice(5)->setSpecialFromDate('2020-01-01');
$products->save($product);
foreach ($om->create(\Magento\Indexer\Model\Indexer\CollectionFactory::class)->create()->getItems() as $indexer) {
    $indexer->reindexAll();
}
$check('reindex all indexers', true);

$collection = $om->create(\Magento\Catalog\Model\ResourceModel\Product\Collection::class);
$collection->setStoreId(1)->addCategoryFilter($category)->addPriceData(0, 1)->addAttributeToSort('price', 'ASC');
$skus = array_map(static fn ($item) => substr($item->getSku(), 6, 1), array_values($collection->getItems()));
$check('sort by final price', $skus === ['c', 'b', 'a'], implode(',', $skus));

$collection = $om->create(\Magento\Catalog\Model\ResourceModel\Product\Collection::class);
$collection->addAttributeToFilter('name', ['like' => "%$suffix"])->addAttributeToFilter('price', ['gteq' => 20]);
$check('filter by attributes', $collection->getSize() === 2, (string) $collection->getSize());

$quoted = $connection->quoteIdentifier('price; DROP TABLE x --');
$check('identifiers are quoted', in_array($quoted[0], ['"', '`'], true), $quoted);

$config = $connection->getTableName('core_config_data');
$path = ['path = ?' => "smoke/$suffix"];
$connection->insert($config, ['path' => "smoke/$suffix", 'value' => 'a', 'updated_at' => '2020-01-01 00:00:00']);
$updatedAt = static fn () => substr(
    (string) $connection->fetchOne("SELECT updated_at FROM $config WHERE path = ?", ["smoke/$suffix"]),
    0,
    10
);
$connection->update($config, ['value' => 'a'], $path);
$unchanged = $updatedAt();
$connection->update($config, ['value' => 'b'], $path);
$check('update date follows real changes only', $unchanged === '2020-01-01' && $updatedAt() > $unchanged, $updatedAt());
$connection->delete($config, $path);

$store = $om->get(\Magento\Store\Model\StoreManagerInterface::class)->getStore(1);
$quote = $om->create(\Magento\Quote\Model\Quote::class);
$quote->setStore($store)->setCustomerIsGuest(true)->setCustomerEmail("smoke-$suffix@example.com")->setCheckoutMethod('guest');
$quote->addProduct($products->get("smoke-b-$suffix"), 2);
$address = ['firstname' => 'A', 'lastname' => 'B', 'street' => 'Street 1', 'city' => 'Austin', 'country_id' => 'US',
    'region_id' => 57, 'postcode' => '78701', 'telephone' => '5555555555', 'email' => "smoke-$suffix@example.com"];
$quote->getBillingAddress()->addData($address);
$quote->getShippingAddress()->addData($address)->setCollectShippingRates(true)->setShippingMethod('flatrate_flatrate');
$quote->getPayment()->setQuote($quote)->setMethod('checkmo');
$quote->collectTotals();
$om->get(\Magento\Quote\Api\CartRepositoryInterface::class)->save($quote);
$order = $om->get(\Magento\Quote\Api\CartManagementInterface::class)->submit($quote);
$total = $connection->fetchRow(
    $connection->select()->from($connection->getTableName('sales_order'), ['increment_id', 'subtotal', 'grand_total'])
        ->where('entity_id = ?', $order->getId())
);
$check(
    'place a guest order',
    (float) $total['subtotal'] === 21.1 && (float) $total['grand_total'] === 31.1,
    sprintf('order %s, total %.2f', $total['increment_id'], $total['grand_total'])
);
