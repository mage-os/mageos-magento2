<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Directory\Model;

use Magento\Directory\Api\CountryInformationAcquirerInterface;
use Magento\Directory\Api\Data\CountryInformationInterface;
use Magento\Directory\Model\ResourceModel\Region as RegionResource;
use Magento\Directory\Model\ResourceModel\Region\CollectionFactory;
use Magento\Framework\Reflection\DataObjectProcessor;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Ups\Model\Carrier as UpsCarrier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Verify that ISO aliases resolve existing regions without changing stored codes.
 */
class RegionIsoCodeTest extends TestCase
{
    /**
     * @var RegionFactory
     */
    private RegionFactory $regionFactory;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->regionFactory = Bootstrap::getObjectManager()->get(RegionFactory::class);
    }

    /**
     * @param string $country
     * @param string $storedCode
     * @param string $alias
     */
    #[DataProvider('regionAliases')]
    public function testAliasResolvesToExistingRegion(string $country, string $storedCode, string $alias): void
    {
        $stored = $this->regionFactory->create()->loadByCode($storedCode, $country);
        $region = $this->regionFactory->create()->loadByCode($alias, $country);

        self::assertNotNull($stored->getId());
        self::assertSame($stored->getId(), $region->getId());
        self::assertSame($storedCode, $region->getCode());
        self::assertSame($stored->getName(), $region->getName());
    }

    /**
     * @return string[][]
     */
    public static function regionAliases(): array
    {
        return [
            'legacy code from suffix' => ['DE', 'BAY', 'BY'],
            'legacy code from full code' => ['DE', 'BAY', 'DE-BY'],
            'leading zero' => ['FR', '1', '01'],
            'prefixed numeric code' => ['FR', '1', 'FR-01'],
            'stored full code' => ['UA', 'UA-71', '71'],
            'stored suffix' => ['US', 'CA', 'US-CA'],
        ];
    }

    public function testConflictingCountryPrefixDoesNotResolveToLocalSuffix(): void
    {
        self::assertSame('Cagliari', $this->regionFactory->create()->loadByCode('CA', 'IT')->getDefaultName());
        self::assertNull($this->regionFactory->create()->loadByCode('US-CA', 'IT')->getId());
    }

    public function testAddressAndPaymentFiltersUseTheCountryForCodeAliases(): void
    {
        $country = Bootstrap::getObjectManager()->create(Country::class)->loadByCode('DE');
        $id = $this->regionFactory->create()->loadByCode('BAW', 'DE')->getId();
        $codes = $country->getRegionCollection()->addRegionCodeFilter('BW');
        self::assertSame('BAW', $codes->getItemById($id)->getCode());
        self::assertSame(1, $codes->getSize());
        foreach (['DE-BW', 'BW', 'BAW', 'Baden-Württemberg'] as $input) {
            $regions = $country->getRegionCollection()->addRegionCodeOrNameFilter($input)->setPageSize(1);
            self::assertSame($id, $regions->getFirstItem()->getId());
        }
        self::assertSame(0, $country->getRegionCollection()->addRegionCodeFilter('AT-BW')->getSize());

        $unscoped = Bootstrap::getObjectManager()->get(CollectionFactory::class)->create();
        self::assertNull($unscoped->addRegionCodeFilter('BW')->getItemById($id));
    }

    public function testCountryInformationPreservesStoredCodeAndExposesIsoSuffix(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $country = $objectManager->get(CountryInformationAcquirerInterface::class)->getCountryInfo('FR');
        $result = $objectManager->get(DataObjectProcessor::class)->buildOutputDataArray(
            $country,
            CountryInformationInterface::class
        );
        $regions = array_column($result['available_regions'], null, 'code');
        self::assertSame('01', $regions['1']['extension_attributes']['iso_code']);
        self::assertSame('75C', $regions['75']['extension_attributes']['iso_code']);
    }

    #[DbIsolation(true)]
    public function testLegacyCodeStillResolvesAfterMerchantSwitchesToIsoSuffix(): void
    {
        $region = $this->regionFactory->create()->loadByCode('BAY', 'DE');
        $region->setCode('BY');
        Bootstrap::getObjectManager()->get(RegionResource::class)->save($region);

        $legacy = $this->regionFactory->create()->loadByCode('BAY', 'DE');
        self::assertSame($region->getId(), $legacy->getId());
        self::assertSame('BY', $legacy->getCode());
    }

    /**
     * @param string $merchantCode
     */
    #[DataProvider('merchantCodes')]
    #[DbIsolation(true)]
    public function testExactMerchantCodeWinsButAmbiguousAliasDoesNotResolve(string $merchantCode): void
    {
        $custom = $this->regionFactory->create();
        $custom->setCountryId('DE')->setCode($merchantCode)->setDefaultName('Custom region');
        Bootstrap::getObjectManager()->get(RegionResource::class)->save($custom);

        $exact = $this->regionFactory->create()->loadByCode('BY', 'DE');
        self::assertSame((int)$custom->getId(), (int)$exact->getId());
        self::assertSame('Bayern', $this->regionFactory->create()->loadByCode('BAY', 'DE')->getDefaultName());
        self::assertNull($this->regionFactory->create()->loadByCode('DE-BY', 'DE')->getId());

        $country = Bootstrap::getObjectManager()->create(Country::class)->loadByCode('DE');
        $regions = $country->getRegionCollection()->addRegionCodeFilter('BY');
        self::assertSame([(string)$custom->getId()], $regions->getAllIds());
        $ambiguous = $country->getRegionCollection()->addRegionCodeOrNameFilter('DE-BY')->setPageSize(1);
        self::assertSame(0, $ambiguous->getSize());

        $service = Bootstrap::getObjectManager()->get(CountryInformationAcquirerInterface::class);
        foreach ($service->getCountryInfo('DE')->getAvailableRegions() as $region) {
            if (in_array($region->getCode(), [$merchantCode, 'BAY'], true)) {
                self::assertNull($region->getExtensionAttributes()->getIsoCode());
            }
        }
    }

    /**
     * @return string[][]
     */
    public static function merchantCodes(): array
    {
        return [
            'literal suffix' => ['BY'],
            'case-insensitive database match' => ['by'],
        ];
    }

    #[DbIsolation(true)]
    public function testPaymentLookupPrefersAnExactRegionNameOverAnAlias(): void
    {
        $custom = $this->regionFactory->create();
        $custom->setCountryId('DE')->setCode('XYZ')->setDefaultName('BY');
        $resource = Bootstrap::getObjectManager()->get(RegionResource::class);
        $resource->save($custom);
        // PayPal takes the first result sorted by localized name. Bayern sorts before BY.
        $resource->getConnection()->insert(
            $resource->getTable('directory_country_region_name'),
            ['locale' => 'en_US', 'region_id' => $custom->getId(), 'name' => 'BY']
        );

        $country = Bootstrap::getObjectManager()->create(Country::class)->loadByCode('DE');
        $regions = $country->getRegionCollection()->addRegionCodeOrNameFilter('BY')->setPageSize(1);
        self::assertSame('XYZ', $regions->getFirstItem()->getCode());
        self::assertSame(1, $regions->getSize());
    }

    public function testLasPalmasAliasPreservesUpsCanaryIslandsDestination(): void
    {
        $region = $this->regionFactory->create()->loadByCode('ES-GC', 'ES');
        self::assertSame('Las Palmas', $region->getCode());

        $request = new RateRequest([
            'orig_country' => 'US',
            'orig_region_code' => 'CA',
            'dest_country_id' => 'ES',
            'dest_region_code' => $region->getCode(),
            'dest_postcode' => '35001',
            'package_weight' => 1,
        ]);
        $carrier = Bootstrap::getObjectManager()->create(UpsCarrier::class);
        $carrier->setRequest($request);
        $rawRequest = (new \ReflectionProperty($carrier, '_rawRequest'))->getValue($carrier);
        self::assertSame('IC', $rawRequest->getDestCountry());
    }
}
