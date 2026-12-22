<?php
/**
 * Copyright 2026 Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Eav\Model\TypeLocator;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Config;
use Magento\Framework\Webapi\ServiceInputProcessor;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Save a multiselect custom attribute from web API input
 */
class MultiselectAttributeInputTest extends TestCase
{
    /**
     * @param bool $asArray
     * @return void
     */
    #[DataProvider('inputFormatDataProvider')]
    #[DbIsolation(true)]
    #[DataFixture('Magento/Catalog/_files/multiselect_attribute.php')]
    public function testSaveProductFromWebapiInput(bool $asArray): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $attribute = $objectManager->get(Config::class)->getAttribute(Product::ENTITY, 'multiselect_attribute');
        $values = array_filter(array_column($attribute->getSource()->getAllOptions(false), 'value'));
        $optionIds = array_slice(array_map('strval', array_values($values)), 0, 2);
        self::assertCount(2, $optionIds);

        $sku = $asArray ? 'multiselect-input-array' : 'multiselect-input-string';
        $input = [
            'product' => [
                'sku' => $sku,
                'name' => 'Multiselect input',
                'price' => 10,
                'type_id' => 'simple',
                'attribute_set_id' => 4,
                'custom_attributes' => [
                    [
                        'attribute_code' => 'multiselect_attribute',
                        'value' => $asArray ? $optionIds : implode(',', $optionIds),
                    ],
                ],
            ],
        ];
        [$product] = $objectManager->get(ServiceInputProcessor::class)
            ->process(ProductRepositoryInterface::class, 'save', $input);
        $productRepository = $objectManager->get(ProductRepositoryInterface::class);
        $productRepository->save($product);

        $saved = $productRepository->get($sku, false, null, true);
        self::assertSame(
            implode(',', $optionIds),
            $saved->getCustomAttribute('multiselect_attribute')->getValue()
        );
    }

    /**
     * @return array
     */
    public static function inputFormatDataProvider(): array
    {
        return [
            'array of option ids' => [true],
            'comma-separated option ids' => [false],
        ];
    }
}
