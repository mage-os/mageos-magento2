<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 */
declare(strict_types=1);

namespace Magento\OfflineShipping\Model\Quote;

use Magento\Bundle\Test\Fixture\AddProductToCart as AddBundleProductToCartFixture;
use Magento\Bundle\Test\Fixture\Option as BundleOptionFixture;
use Magento\Bundle\Test\Fixture\Product as BundleProductFixture;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Checkout\Test\Fixture\SetShippingAddress as SetShippingAddressFixture;
use Magento\OfflineShipping\Test\Fixture\TablerateFixture;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Quote\Model\Quote\Address\RateRequestFactory;
use Magento\Quote\Test\Fixture\GuestCart as GuestCartFixture;
use Magento\SalesRule\Model\Rule;
use Magento\SalesRule\Test\Fixture\ProductCondition as ProductConditionFixture;
use Magento\SalesRule\Test\Fixture\Rule as RuleFixture;
use Magento\Tax\Test\Fixture\ProductTaxClass as ProductTaxClassFixture;
use Magento\Tax\Test\Fixture\TaxRate as TaxRateFixture;
use Magento\Tax\Test\Fixture\TaxRule as TaxRuleFixture;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorage;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Test table rates by price for discounts applied on prices including tax
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class TablerateDiscountInclTaxTest extends TestCase
{
    /**
     * @var DataFixtureStorage
     */
    private $fixtures;

    /**
     * @var RateRequest[]
     */
    private $rateRequests = [];

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->fixtures = $objectManager->get(DataFixtureStorageManager::class)->getStorage();

        $rateRequestFactory = $this->createStub(RateRequestFactory::class);
        $rateRequestFactory->method('create')->willReturnCallback(
            function () use ($objectManager) {
                return $this->rateRequests[] = $objectManager->create(RateRequest::class);
            }
        );
        $objectManager->addSharedInstance($rateRequestFactory, RateRequestFactory::class, true);
    }

    /**
     * @param string $coupon
     * @param float[] $itemDiscounts
     * @param float $packageValue
     * @param float $shippingPrice
     * @return void
     */
    #[
        DataProvider('dynamicBundleDataProvider'),
        AppIsolation(true),
        Config('tax/calculation/price_includes_tax', 0, 'store', 'default'),
        Config('tax/calculation/discount_tax', 1, 'store', 'default'),
        Config('tax/calculation/apply_after_discount', 1, 'store', 'default'),
        Config('carriers/tablerate/active', 1, 'store', 'default'),
        Config('carriers/tablerate/condition_name', 'package_value_with_discount', 'store', 'default'),
        DataFixture(TablerateFixture::class, [
            'condition_name' => 'package_value_with_discount', 'condition_value' => 0, 'price' => 15
        ]),
        DataFixture(TablerateFixture::class, [
            'condition_name' => 'package_value_with_discount', 'condition_value' => 25, 'price' => 10
        ]),
        DataFixture(ProductTaxClassFixture::class, as: 'product_tax_class'),
        DataFixture(TaxRateFixture::class, ['rate' => 20], 'tax_rate'),
        DataFixture(
            TaxRuleFixture::class,
            [
                'customer_tax_class_ids' => [3],
                'product_tax_class_ids' => ['$product_tax_class.classId$'],
                'tax_rate_ids' => ['$tax_rate.id$']
            ]
        ),
        DataFixture(
            ProductFixture::class,
            ['price' => 20, 'custom_attributes' => ['tax_class_id' => '$product_tax_class.classId$']],
            'taxed'
        ),
        DataFixture(ProductFixture::class, ['price' => 30, 'custom_attributes' => ['tax_class_id' => 0]], 'untaxed'),
        DataFixture(BundleOptionFixture::class, ['product_links' => ['$taxed$']], 'opt1'),
        DataFixture(BundleOptionFixture::class, ['product_links' => ['$untaxed$']], 'opt2'),
        DataFixture(BundleProductFixture::class, ['_options' => ['$opt1$', '$opt2$']], 'bundle'),
        DataFixture(ProductConditionFixture::class, ['attribute' => 'sku', 'value' => '$bundle.sku$'], 'on_bundle'),
        DataFixture(ProductConditionFixture::class, ['attribute' => 'sku', 'value' => '$taxed.sku$'], 'on_taxed'),
        DataFixture(
            RuleFixture::class,
            [
                'coupon_code' => 'bundle_full', 'simple_action' => Rule::BY_PERCENT_ACTION,
                'discount_amount' => 100, 'actions' => ['$on_bundle$']
            ]
        ),
        DataFixture(
            RuleFixture::class,
            [
                'coupon_code' => 'bundle_half', 'simple_action' => Rule::BY_PERCENT_ACTION,
                'discount_amount' => 50, 'actions' => ['$on_bundle$']
            ]
        ),
        DataFixture(
            RuleFixture::class,
            [
                'coupon_code' => 'child_full', 'simple_action' => Rule::BY_PERCENT_ACTION,
                'discount_amount' => 100, 'actions' => ['$on_taxed$']
            ]
        ),
        DataFixture(GuestCartFixture::class, as: 'cart'),
        DataFixture(
            AddBundleProductToCartFixture::class,
            [
                'cart_id' => '$cart.id$', 'product_id' => '$bundle.id$',
                'selections' => [['$taxed.id$'], ['$untaxed.id$']], 'qty' => 1
            ]
        ),
        DataFixture(SetShippingAddressFixture::class, ['cart_id' => '$cart.id$']),
    ]
    public function testDynamicBundleWithDifferentTax(
        string $coupon,
        array $itemDiscounts,
        float $packageValue,
        float $shippingPrice
    ): void {
        $quote = $this->collectRates($coupon);

        $actualDiscounts = [];
        foreach ($quote->getAllItems() as $item) {
            if ($item->getParentItem()) {
                $actualDiscounts[(int)$item->getBaseRowTotal()] = (float)$item->getBaseDiscountAmount();
            }
        }
        $this->assertEquals($itemDiscounts, $actualDiscounts);
        $this->assertNotEmpty($this->rateRequests);
        $this->assertEqualsWithDelta(
            $packageValue,
            end($this->rateRequests)->getPackageValueWithDiscount(),
            0.0001
        );
        $rate = $quote->getShippingAddress()->getShippingRateByCode('tablerate_bestway');
        $this->assertNotFalse($rate, 'Table rate is not available');
        $this->assertEquals($shippingPrice, $rate->getPrice());
    }

    /**
     * @return array
     */
    public static function dynamicBundleDataProvider(): array
    {
        return [
            '100% off the bundle' => ['bundle_full', [20 => 24.0, 30 => 30.0], 0.0, 15.0],
            '50% off the bundle' => ['bundle_half', [20 => 12.0, 30 => 15.0], 25.0, 10.0],
            '100% off one child' => ['child_full', [20 => 24.0, 30 => 0.0], 30.0, 10.0],
        ];
    }

    /**
     * Apply the coupon and collect the shipping rates
     *
     * @param string $coupon
     * @return Quote
     */
    private function collectRates(string $coupon): Quote
    {
        // The repository returns the quote from the fixtures, which doesn't use the mocked factory
        $quote = Bootstrap::getObjectManager()->create(Quote::class);
        $quote->load($this->fixtures->get('cart')->getId());
        $quote->setCouponCode($coupon);
        $quote->getShippingAddress()->setCollectShippingRates(true);
        $quote->setTotalsCollectedFlag(false);
        $quote->collectTotals();

        return $quote;
    }
}
