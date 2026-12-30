<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Tax\Test\Unit\Model\Calculation;

use Magento\Framework\DataObject;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Tax\Api\Data\AppliedTaxInterfaceFactory;
use Magento\Tax\Api\Data\AppliedTaxRateInterfaceFactory;
use Magento\Tax\Api\Data\QuoteDetailsItemInterface;
use Magento\Tax\Api\Data\TaxDetailsItemInterfaceFactory;
use Magento\Tax\Api\TaxClassManagementInterface;
use Magento\Tax\Model\Calculation;
use Magento\Tax\Model\Calculation\RowBaseCalculator;
use Magento\Tax\Model\Calculation\TotalBaseCalculator;
use Magento\Tax\Model\Calculation\UnitBaseCalculator;
use Magento\Tax\Model\Config;
use Magento\Tax\Model\TaxDetails\AppliedTax;
use Magento\Tax\Model\TaxDetails\ItemDetails;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A discount on prices including tax must not reduce a row with a price excluding tax below zero
 */
class ExcessDiscountCompensationTest extends TestCase
{
    private const STORE_ID = 1;
    private const TAX_RATE = 20;

    /**
     * @param string $calculatorClass
     * @param float $price
     * @param int $quantity
     * @param float $discount
     * @param bool $isDiscountOnPriceInclTax
     * @param bool $isTaxAppliedAfterDiscount
     * @param float $expectedTax
     * @param float $expectedCompensation
     * @return void
     */
    #[DataProvider('discountDataProvider')]
    public function testCalculate(
        string $calculatorClass,
        float $price,
        int $quantity,
        float $discount,
        bool $isDiscountOnPriceInclTax,
        bool $isTaxAppliedAfterDiscount,
        float $expectedTax,
        float $expectedCompensation
    ): void {
        $objectManager = new ObjectManager($this);
        $config = $this->createMock(Config::class);
        $config->method('discountTax')->with(self::STORE_ID)->willReturn($isDiscountOnPriceInclTax);
        $config->method('applyTaxAfterDiscount')->with(self::STORE_ID)->willReturn($isTaxAppliedAfterDiscount);

        $calculationTool = $this->createPartialMock(Calculation::class, ['round', 'getRate', 'getAppliedRates']);
        $calculationTool->method('round')->willReturnCallback(fn ($amount) => round((float)$amount, 2));
        $calculationTool->method('getRate')->willReturn(self::TAX_RATE);
        $calculationTool->method('getAppliedRates')
            ->willReturn([['id' => 'tax', 'percent' => self::TAX_RATE, 'rates' => []]]);

        $taxDetailsItemFactory = $this->createPartialMock(TaxDetailsItemInterfaceFactory::class, ['create']);
        $taxDetailsItemFactory->method('create')->willReturn($objectManager->getObject(ItemDetails::class));
        $appliedTaxFactory = $this->createPartialMock(AppliedTaxInterfaceFactory::class, ['create']);
        $appliedTaxFactory->method('create')->willReturn($objectManager->getObject(AppliedTax::class));

        $item = $this->createMock(QuoteDetailsItemInterface::class);
        $item->method('getIsTaxIncluded')->willReturn(false);
        $item->method('getUnitPrice')->willReturn($price);
        $item->method('getDiscountAmount')->willReturn($discount);

        $calculator = new $calculatorClass(
            $this->createMock(TaxClassManagementInterface::class),
            $taxDetailsItemFactory,
            $appliedTaxFactory,
            $this->createMock(AppliedTaxRateInterfaceFactory::class),
            $calculationTool,
            $config,
            self::STORE_ID,
            new DataObject()
        );
        $result = $calculator->calculate($item, $quantity);

        $this->assertEqualsWithDelta($expectedTax, $result->getRowTax(), 0.0001);
        $this->assertEqualsWithDelta($expectedCompensation, $result->getDiscountTaxCompensationAmount(), 0.0001);
    }

    /**
     * @return iterable
     */
    public static function discountDataProvider(): iterable
    {
        foreach ([UnitBaseCalculator::class, RowBaseCalculator::class, TotalBaseCalculator::class] as $class) {
            $name = substr($class, strrpos($class, '\\') + 1);
            yield "$name: row fully discounted" => [$class, 20.0, 1, 24.0, true, true, 0.0, 4.0];
            yield "$name: discount between excl. and incl. tax" => [$class, 10.0, 2, 22.0, true, true, 0.0, 2.0];
            yield "$name: discount equal to row total excl. tax" => [$class, 20.0, 1, 20.0, true, true, 0.0, 0.0];
            yield "$name: discount below row total excl. tax" => [$class, 20.0, 1, 12.0, true, true, 1.6, 0.0];
            yield "$name: tax before discount" => [$class, 20.0, 1, 24.0, true, false, 4.0, 0.0];
            yield "$name: discount on price excl. tax" => [$class, 20.0, 1, 24.0, false, true, 0.0, 0.0];
        }
        // 5 x 4.00 including tax is 20.00, but the row is 16.65 plus 3.33 tax when the tax is rounded per row
        yield 'RowBaseCalculator: rounded unit price'
            => [RowBaseCalculator::class, 3.33, 5, 20.0, true, false, 3.33, 0.02];
        yield 'TotalBaseCalculator: rounded unit price'
            => [TotalBaseCalculator::class, 3.33, 5, 20.0, true, false, 3.33, 0.02];
    }
}
