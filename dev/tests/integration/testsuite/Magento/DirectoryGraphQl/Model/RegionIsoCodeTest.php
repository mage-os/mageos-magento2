<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\DirectoryGraphQl\Model;

use Magento\Directory\Model\RegionFactory;
use Magento\Directory\Model\ResourceModel\Region as RegionResource;
use Magento\Framework\App\Area;
use Magento\Framework\GraphQl\Query\Fields;
use Magento\Framework\GraphQl\Query\QueryParser;
use Magento\Framework\GraphQl\Query\QueryProcessor;
use Magento\Framework\GraphQl\Schema\SchemaGeneratorInterface;
use Magento\GraphQl\Model\Query\ContextFactoryInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Clients can request ISO suffixes without losing the stored region code.
 */
#[AppArea(Area::AREA_GRAPHQL)]
class RegionIsoCodeTest extends TestCase
{
    public function testAvailableRegionsIncludeNullableIsoCode(): void
    {
        $countries = $this->queryCountries();
        $germany = array_column($countries['de']['available_regions'], 'iso_code', 'code');
        self::assertSame('BY', $germany['BAY']);
        self::assertSame('BW', $germany['BAW']);
        self::assertSame('NW', $germany['NRW']);
        $us = array_column($countries['us']['available_regions'], 'iso_code', 'code');
        self::assertSame('CA', $us['CA']);
        self::assertNull($us['AE']);
    }

    #[DbIsolation(true)]
    public function testMixedCaseMerchantCodeSuppressesAmbiguousIsoSuffix(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $region = $objectManager->get(RegionFactory::class)->create();
        $region->setCountryId('DE')->setCode('by')->setDefaultName('Custom region');
        $objectManager->get(RegionResource::class)->save($region);

        $germany = array_column($this->queryCountries()['de']['available_regions'], 'iso_code', 'code');
        self::assertNull($germany['BAY']);
        self::assertNull($germany['by']);
        self::assertSame('BW', $germany['BAW']);
    }

    /**
     * @return array
     */
    private function queryCountries(): array
    {
        $objectManager = Bootstrap::getObjectManager();
        $query = $objectManager->get(QueryParser::class)->parse(
            '{ de: country(id: "DE") { available_regions { code iso_code } }
               us: country(id: "US") { available_regions { code iso_code } } }'
        );
        $objectManager->get(Fields::class)->setQuery($query);
        $result = $objectManager->get(QueryProcessor::class)->process(
            $objectManager->get(SchemaGeneratorInterface::class)->generate(),
            $query,
            $objectManager->get(ContextFactoryInterface::class)->create()
        );

        self::assertArrayNotHasKey('errors', $result);
        return $result['data'];
    }
}
