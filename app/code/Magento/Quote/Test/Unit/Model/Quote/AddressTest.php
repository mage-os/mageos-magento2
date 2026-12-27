<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Quote\Test\Unit\Model\Quote;

use PHPUnit\Framework\Attributes\DataProvider;
use Magento\Directory\Model\Currency;
use Magento\Directory\Model\Region;
use Magento\Directory\Model\RegionFactory;
use Magento\Framework\App\Config;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Address\CustomAttributeListInterface;
use Magento\Quote\Model\Quote\Address\Rate;
use Magento\Quote\Model\Quote\Address\RateCollectorInterface;
use Magento\Quote\Model\Quote\Address\RateCollectorInterfaceFactory;
use Magento\Quote\Model\Quote\Address\RateFactory;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Quote\Model\Quote\Address\RateRequestFactory;
use Magento\Quote\Model\Quote\Address\RateResult\AbstractResult;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\ResourceModel\Quote\Address\Item\Collection;
use Magento\Quote\Model\ResourceModel\Quote\Address\Item\CollectionFactory;
use Magento\Quote\Model\ResourceModel\Quote\Address\Rate\Collection as RatesCollection;
use Magento\Quote\Model\ResourceModel\Quote\Address\Rate\CollectionFactory as RateCollectionFactory;
use Magento\Shipping\Model\Rate\Result;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Test class for sales quote address model
 *
 * @see \Magento\Quote\Model\Quote\Address
 * @SuppressWarnings(PHPMD.TooManyFields)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class AddressTest extends TestCase
{
    use MockCreationTrait;

    /**
     * @var Address
     */
    private $address;

    /**
     * @var Quote|MockObject
     */
    private $quote;

    /**
     * @var CustomAttributeListInterface|MockObject
     */
    private $attributeList;

    /**
     * @var Config|MockObject
     */
    private $scopeConfig;

    /**
     * @var RateRequestFactory|MockObject
     */
    private $requestFactory;

    /**
     * @var RateFactory|MockObject
     */
    private $addressRateFactory;

    /**
     * @var RateCollectionFactory|MockObject
     */
    private $rateCollectionFactory;

    /**
     * @var RateCollectorInterfaceFactory|MockObject
     */
    private $rateCollector;

    /**
     * @var RateCollectorInterface|MockObject
     */
    private $rateCollection;

    /**
     * @var CollectionFactory|MockObject
     */
    private $itemCollectionFactory;

    /**
     * @var RegionFactory|MockObject
     */
    private $regionFactory;

    /**
     * @var StoreManagerInterface|MockObject
     */
    private $storeManager;

    /**
     * @var StoreInterface|MockObject
     */
    private $store;

    /**
     * @var WebsiteInterface|MockObject
     */
    private $website;

    /**
     * @var Region|MockObject
     */
    private $region;

    /**
     * @var Json|MockObject
     */
    protected $serializer;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $objectManager = new ObjectManager($this);

        $this->scopeConfig = $this->createMock(Config::class);
        $this->serializer = new Json();

        $this->requestFactory = $this->getMockBuilder(RateRequestFactory::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->addressRateFactory = $this->getMockBuilder(RateFactory::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->rateCollector = $this->getMockBuilder(RateCollectorInterfaceFactory::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->rateCollectionFactory = $this->getMockBuilder(RateCollectionFactory::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->rateCollection = $this->createPartialMockWithReflection(
            RateCollectorInterface::class,
            ['collectRates', 'getResult']
        );
        $this->rateCollection->method('collectRates')->willReturnSelf();

        $this->itemCollectionFactory = $this->getMockBuilder(CollectionFactory::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->regionFactory = $this->getMockBuilder(RegionFactory::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->region = $this->getMockBuilder(Region::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->storeManager = $this->createMock(StoreManagerInterface::class);

        $this->store = $this->getMockBuilder(Store::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getBaseCurrency', 'getCurrentCurrency', 'getCurrentCurrencyCode', 'getWebsiteId'])
            ->getMock();

        $this->website = $this->createMock(WebsiteInterface::class);

        $this->attributeList = $this->createMock(
            CustomAttributeListInterface::class
        );
        $this->attributeList->method('getAttributes')->willReturn([]);

        $this->address = $objectManager->getObject(
            Address::class,
            [
                'attributeList' => $this->attributeList,
                'scopeConfig' => $this->scopeConfig,
                'serializer' => $this->serializer,
                'storeManager' => $this->storeManager,
                '_itemCollectionFactory' => $this->itemCollectionFactory,
                '_rateRequestFactory' => $this->requestFactory,
                '_rateCollectionFactory' => $this->rateCollectionFactory,
                '_rateCollector' => $this->rateCollector,
                '_regionFactory' => $this->regionFactory,
                '_addressRateFactory' => $this->addressRateFactory
            ]
        );
        $this->quote = $this->createMock(Quote::class);
        $this->address->setQuote($this->quote);
    }

    /**
     * @return void
     */
    public function testValidateMinimumAmountDisabled(): void
    {
        $storeId = 1;

        $this->quote->expects($this->once())
            ->method('getStoreId')
            ->willReturn($storeId);

        $this->scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->with('sales/minimum_order/active', ScopeInterface::SCOPE_STORE, $storeId)
            ->willReturn(false);

        $this->assertTrue($this->address->validateMinimumAmount());
    }

    /**
     * Provide data for test different cases
     *
     * @param void
     * @return array
     */
    public static function getDataProvider(): array
    {
        return [
            'Non-virtual Quote' => [
                'scopeConfigValues' => [
                    ['sales/minimum_order/active', ScopeInterface::SCOPE_STORE, 1, true],
                    ['sales/minimum_order/amount', ScopeInterface::SCOPE_STORE, 1, 20],
                    ['sales/minimum_order/include_discount_amount', ScopeInterface::SCOPE_STORE, 1, true],
                    ['sales/minimum_order/tax_including', ScopeInterface::SCOPE_STORE, 1, true]
                ],
                'address' => [
                    'setAddressType' => 'billing'
                ],
                'quote' => [
                    'getStoreId' => 1,
                    'getIsVirtual' => false
                ],
                'result' => true
            ],
            'With Shipping Discount' => [
                'scopeConfigValues' => [
                    ['sales/minimum_order/active', ScopeInterface::SCOPE_STORE, 1, true],
                    ['sales/minimum_order/amount', ScopeInterface::SCOPE_STORE, 1, 2],
                    ['sales/minimum_order/include_discount_amount', ScopeInterface::SCOPE_STORE, 1, true],
                    ['sales/minimum_order/tax_including', ScopeInterface::SCOPE_STORE, 1, true]
                ],
                'address' => [
                    'setBaseSubtotal' => 25.00,
                    'setBaseDiscountAmount' => -27.60,
                    'setBaseShippingDiscountAmount' => 4.6,
                    'setAddressType' => 'shipping'
                ],
                'quote' => [
                    'getStoreId' => 1,
                    'getIsVirtual' => false
                ],
                'result' => true
            ]
        ];
    }

    #[DataProvider('getDataProvider')]
    public function testValidateMinimumAmount(
        array $scopeConfigValues,
        array $address,
        array $quote,
        bool $result
    ): void {
        foreach ($quote as $method => $value) {
            $this->quote->expects($this->once())
                ->method($method)
                ->willReturn($value);
        }

        foreach ($address as $setter => $value) {
            $this->address->$setter($value);
        }

        $this->scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->willReturnMap($scopeConfigValues);

        $this->assertEquals($result, $this->address->validateMinimumAmount());
    }

    /**
     * @return void
     */
    public function testValidateMiniumumAmountWithoutDiscount(): void
    {
        $storeId = 1;
        $scopeConfigValues = [
            ['sales/minimum_order/active', ScopeInterface::SCOPE_STORE, $storeId, true],
            ['sales/minimum_order/amount', ScopeInterface::SCOPE_STORE, $storeId, 20],
            ['sales/minimum_order/include_discount_amount', ScopeInterface::SCOPE_STORE, $storeId, false],
            ['sales/minimum_order/tax_including', ScopeInterface::SCOPE_STORE, $storeId, true]
        ];

        $this->quote->expects($this->once())
            ->method('getStoreId')
            ->willReturn($storeId);
        $this->quote->expects($this->once())
            ->method('getIsVirtual')
            ->willReturn(false);

        $this->scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->willReturnMap($scopeConfigValues);

        $this->assertTrue($this->address->validateMinimumAmount());
    }

    /**
     * @return void
     */
    public function testValidateMinimumAmountNegative(): void
    {
        $storeId = 1;
        $scopeConfigValues = [
            ['sales/minimum_order/active', ScopeInterface::SCOPE_STORE, $storeId, true],
            ['sales/minimum_order/amount', ScopeInterface::SCOPE_STORE, $storeId, 20],
            ['sales/minimum_order/include_discount_amount', ScopeInterface::SCOPE_STORE, $storeId, true],
            ['sales/minimum_order/tax_including', ScopeInterface::SCOPE_STORE, $storeId, true]
        ];

        $this->quote->expects($this->once())
            ->method('getStoreId')
            ->willReturn($storeId);
        $this->quote->expects($this->once())
            ->method('getIsVirtual')
            ->willReturn(false);
        $this->address->setAddressType(Address::TYPE_SHIPPING);

        $this->scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->willReturnMap($scopeConfigValues);

        $this->assertTrue($this->address->validateMinimumAmount());
    }

    /**
     * @return void
     */
    public function testSetAndGetAppliedTaxes(): void
    {
        $data = ['data'];
        self::assertInstanceOf(Address::class, $this->address->setAppliedTaxes($data));
        self::assertEquals($data, $this->address->getAppliedTaxes());
    }

    /**
     * Checks a case, when applied taxes are not provided.
     *
     * @return void
     */
    public function testGetAppliedTaxesWithEmptyValue(): void
    {
        $this->address->setData('applied_taxes', null);
        self::assertEquals([], $this->address->getAppliedTaxes());
    }

    /**
     * Test of requesting shipping rates by address
     *
     * @return void
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     */
    public function testRequestShippingRates(): void
    {
        $storeId = 12345;
        $webSiteId = 6789;
        $baseCurrency = $this->createPartialMock(Currency::class, ['convert']);

        $currentCurrency = $this->createPartialMock(Currency::class, ['convert']);

        $currentCurrencyCode = 'UAH';

        $this->quote->method('getStoreId')->willReturn($storeId);

        $this->store->method('getWebsiteId')->willReturn($webSiteId);

        $this->scopeConfig->expects($this->exactly(1))
            ->method('getValue')
            ->with(
                'tax/calculation/price_includes_tax',
                ScopeInterface::SCOPE_STORE,
                $storeId
            )
            ->willReturn(1);

        /** @var RateRequest */
        $request = $this->createPartialMockWithReflection(
            RateRequest::class,
            ['setStoreId', 'setWebsiteId', 'setBaseCurrency', 'setPackageCurrency']
        );

        /** @var Collection */
        $collection = $this->getMockBuilder(Collection::class)
            ->disableOriginalConstructor()
            ->getMock();

        $collection->expects($this->once())
            ->method('setAddressFilter')
            ->willReturnSelf();

        /** @var RatesCollection */
        $ratesCollection = $this->getMockBuilder(RatesCollection::class)
            ->disableOriginalConstructor()
            ->getMock();

        $ratesCollection->expects($this->once())
            ->method('setAddressFilter')
            ->willReturnSelf();

        /** @var Result */
        $rates = $this->getMockBuilder(Result::class)
            ->disableOriginalConstructor()
            ->getMock();

        /** @var  AbstractResult */
        $rateItem = $this->createMock(AbstractResult::class);

        /** @var Rate */
        $rate = $this->getMockBuilder(Rate::class)
            ->disableOriginalConstructor()
            ->getMock();

        $rate->expects($this->once())
            ->method('importShippingRate')
            ->willReturnSelf();

        $rates->expects($this->once())
            ->method('getAllRates')
            ->willReturn([$rateItem]);

        $this->requestFactory->expects($this->once())
            ->method('create')
            ->willReturn($request);

        $this->rateCollectionFactory->expects($this->once())
            ->method('create')
            ->willReturn($ratesCollection);

        $this->rateCollector->expects($this->once())
            ->method('create')
            ->willReturn($this->rateCollection);

        $this->rateCollection->method('getResult')->willReturn($rates);

        $this->itemCollectionFactory->expects($this->once())
            ->method('create')
            ->willReturn($collection);

        $this->regionFactory->expects($this->once())
            ->method('create')
            ->willReturn($this->region);

        $this->region->expects($this->once())
            ->method('loadByCode')
            ->willReturnSelf();

        $this->storeManager->method('getStore')
            ->willReturnCallback(
                function ($arg) use ($storeId,) {
                    if ($arg === $storeId || is_null($arg)) {
                        return $this->store;
                    }
                }
            );

        $this->store->method('getBaseCurrency')
            ->willReturn($baseCurrency);

        $this->store->expects($this->once())
            ->method('getCurrentCurrency')
            ->willReturn($currentCurrency);

        $this->store->expects($this->once())
            ->method('getCurrentCurrencyCode')
            ->willReturn($currentCurrencyCode);

        $this->addressRateFactory->expects($this->once())
            ->method('create')
            ->willReturn($rate);

        $request->expects($this->once())
            ->method('setStoreId')
            ->with($storeId);

        $request->expects($this->once())
            ->method('setWebsiteId')
            ->with($webSiteId);

        $request->expects($this->once())
            ->method('setBaseCurrency')
            ->with($baseCurrency);

        $request->expects($this->once())
            ->method('setPackageCurrency')
            ->with($currentCurrency);

        $baseCurrency->expects($this->once())
            ->method('convert')
            ->with(null, $currentCurrencyCode);

        $this->address->requestShippingRates();
    }

    /**
     * Package value with discount must be on the same tax basis as the subtotal it is calculated from
     *
     * @param int $isPriceInclTax
     * @param int $isDiscountOnPriceInclTax
     * @param array $items
     * @param float $expected
     * @return void
     */
    #[DataProvider('packageValueWithDiscountDataProvider')]
    public function testRequestShippingRatesPackageValueWithDiscount(
        int $isPriceInclTax,
        int $isDiscountOnPriceInclTax,
        array $items,
        float $expected
    ): void {
        $storeId = 1;
        $this->quote->method('getStoreId')->willReturn($storeId);
        $this->storeManager->method('getStore')->willReturn($this->store);
        $this->region->method('loadByCode')->willReturnSelf();
        $this->regionFactory->method('create')->willReturn($this->region);
        $this->scopeConfig->method('getValue')->willReturnMap([
            ['tax/calculation/price_includes_tax', ScopeInterface::SCOPE_STORE, $storeId, $isPriceInclTax],
            ['tax/calculation/discount_tax', ScopeInterface::SCOPE_STORE, $storeId, $isDiscountOnPriceInclTax],
        ]);

        $request = $this->createPartialMock(RateRequest::class, []);
        $this->requestFactory->method('create')->willReturn($request);
        $this->rateCollector->method('create')->willReturn($this->rateCollection);
        $this->rateCollection->method('getResult')->willReturn(null);

        $quoteItems = [];
        $subtotal = $subtotalInclTax = $discount = 0;
        foreach ($items as $itemData) {
            $children = [];
            foreach ($itemData['children'] ?? [] as $childData) {
                $children[] = $this->createQuoteItem($childData);
                $discount += $childData['base_discount_amount'];
            }
            $item = $this->createQuoteItem($itemData, $children);
            foreach ($children as $child) {
                $child->method('getParentItem')->willReturn($item);
            }
            array_push($quoteItems, $item, ...$children);
            $subtotal += $itemData['base_row_total'];
            $subtotalInclTax += $itemData['base_row_total_incl_tax'];
            $discount += $itemData['base_discount_amount'];
        }
        $this->address->setData('cached_items_all', $quoteItems);
        $this->address->setBaseSubtotal($subtotal);
        $this->address->setBaseSubtotalTotalInclTax($subtotalInclTax);
        $this->address->setBaseDiscountAmount(-$discount);

        $this->address->requestShippingRates();

        // Compared strictly, because a rate for "0 and above" is not found for a value like -0.0000000001
        $this->assertSame($expected, (float)$request->getPackageValueWithDiscount());
    }

    /**
     * @return array
     */
    public static function packageValueWithDiscountDataProvider(): array
    {
        $item = static fn (float $rowTotal, float $rowTotalInclTax, float $discount, array $children = []) => [
            'base_row_total' => $rowTotal,
            'base_row_total_incl_tax' => $rowTotalInclTax,
            'base_discount_amount' => $discount,
            'children' => $children,
        ];

        return [
            'discount incl. tax, fully discounted' => [0, 1, [$item(20, 24, 24)], 0.0],
            'discount incl. tax, half discounted' => [0, 1, [$item(20, 24, 12)], 10.0],
            'discount incl. tax, fully discounted with rounded tax' => [0, 1, [$item(9.99, 10.81, 10.81)], 0.0],
            'discount incl. tax, items with different tax' => [
                0, 1, [$item(20, 24, 24), $item(30, 30, 15), $item(10, 10.7, 0)], 25.0
            ],
            'discount incl. tax, free item' => [0, 1, [$item(20, 24, 24), $item(0, 0, 0)], 0.0],
            'discount incl. tax, discounts on bundle children' => [
                0, 1, [$item(30, 35, 0, [$item(20, 24, 24), $item(10, 11, 0)])], 10.0
            ],
            'discount excl. tax' => [0, 0, [$item(20, 24, 20)], 0.0],
            'prices and discount incl. tax' => [1, 1, [$item(20, 24, 24)], 0.0],
        ];
    }

    /**
     * Create quote item with the given amounts
     *
     * @param array $data
     * @param array $children
     * @return Item|MockObject
     */
    private function createQuoteItem(array $data, array $children = []): Item
    {
        unset($data['children']);
        $item = $this->createPartialMock(Item::class, ['getParentItem', 'getChildren', 'isChildrenCalculated']);
        $item->method('getChildren')->willReturn($children);
        $item->method('isChildrenCalculated')->willReturn((bool)$children);
        $item->addData($data);

        return $item;
    }
}
