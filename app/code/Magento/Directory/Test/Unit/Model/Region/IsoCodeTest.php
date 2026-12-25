<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Directory\Test\Unit\Model\Region;

use Magento\Directory\Model\Region\IsoCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IsoCodeTest extends TestCase
{
    #[DataProvider('regionProvider')]
    public function testEquivalentCodesResolveToTheStoredCode(string $country, string $stored, string $suffix): void
    {
        $service = new IsoCode();
        $full = $country . '-' . $suffix;
        $equivalents = array_unique([$stored, $suffix, $full]);
        sort($equivalents, SORT_STRING);

        foreach ($equivalents as $input) {
            self::assertSame($suffix, $service->getSuffix($country, $input));
            $candidates = $service->getCandidates($country, $input);
            self::assertSame($input, $candidates[0]);
            sort($candidates, SORT_STRING);
            self::assertSame($equivalents, $candidates);
            self::assertSame(42, ([$stored => 42] + $service->getAliases($country, [42 => $stored]))[$input]);
        }
    }

    public static function regionProvider(): array
    {
        return [
            'Bavaria' => ['DE', 'BAY', 'BY'],
            'Baden-Württemberg' => ['DE', 'BAW', 'BW'],
            'Vienna' => ['AT', 'WI', '9'],
            'Huila' => ['CO', 'CO-HUL', 'HUI'],
            'Alajuela' => ['CR', 'CR-AL', 'A'],
            'Ida-Virumaa' => ['EE', 'EE-44', '45'],
            'Madrid province' => ['ES', 'Madrid', 'M'],
            'Valencia province' => ['ES', 'Valencia', 'V'],
            'Bizkaia' => ['ES', 'Vizcaya', 'BI'],
            'Canary Islands province' => ['ES', 'Las Palmas', 'GC'],
            'Åland' => ['FI', 'Ahvenanmaa', '01'],
            'Ain' => ['FR', '1', '01'],
            'Paris' => ['FR', '75', '75C'],
            'Odisha' => ['IN', 'OR', 'OD'],
            'Capital region' => ['IS', 'IS-01', '1'],
            'Ādaži' => ['LV', 'Ādažu novads', '011'],
            'Cherkasy' => ['UA', 'UA-71', '71'],
            'American Samoa' => ['US', 'AS', 'AS'],
            'Puerto Rico' => ['US', 'PR', 'PR'],
        ];
    }

    #[DataProvider('unmappedProvider')]
    public function testUnmappedCodesOnlyMatchLiterally(string $country, string $code): void
    {
        $service = new IsoCode();
        self::assertNull($service->getSuffix($country, $code));
        self::assertSame([$code], $service->getCandidates($country, $code));
        self::assertSame([], $service->getAliases($country, [42 => $code]));
    }

    public static function unmappedProvider(): array
    {
        return [
            'conflicting country prefix' => ['DE', 'AT-BY'],
            'double prefix' => ['DE', 'DE-DE-BY'],
            'prefixed legacy abbreviation' => ['DE', 'DE-BAY'],
            'unknown country' => ['ZZ', 'BY'],
            'custom short code' => ['DE', 'XX'],
            'unseeded administrative level' => ['ES', 'ES-MD'],
            'retired municipality' => ['LV', 'Aglonas novads'],
            'merged territories' => ['IN', 'DH'],
            'military destination' => ['US', 'AE'],
            'empty code' => ['DE', ''],
            'zero' => ['FR', '0'],
        ];
    }

    public function testConflictingAndDuplicateCodesHaveNoAliases(): void
    {
        $service = new IsoCode();
        $available = [81 => 'BAY', 99 => 'BY', 80 => 'BAW'];
        self::assertSame([80 => 'BW'], $service->getUniqueSuffixes('DE', $available));
        self::assertSame(['BW' => 80, 'DE-BW' => 80], $service->getAliases('DE', $available));
        self::assertSame([], $service->getAliases('DE', [81 => 'BAY', 999 => 'BAY']));
        self::assertSame([], $service->getAliases('US', [6 => 'AE', 8 => 'AE']));
    }

    public function testLegacyValueResolvesAfterAStoreHasAdoptedIsoCodes(): void
    {
        $service = new IsoCode();
        self::assertSame(81, $service->getAliases('DE', [81 => 'BY'])['BAY']);
        self::assertSame(81, $service->getAliases('DE', [81 => 'DE-BY'])['BAY']);
        self::assertArrayNotHasKey('AT-BY', $service->getAliases('DE', [81 => 'BY']));
    }

    /**
     * Non-standard spellings can block a mapping without creating aliases of their own.
     *
     * @param string $country
     * @param string $stored
     * @param string $custom
     */
    #[DataProvider('merchantCodeProvider')]
    public function testMerchantCodesReserveTheirSpelling(string $country, string $stored, string $custom): void
    {
        $service = new IsoCode();
        $codes = [1 => $stored, 2 => $custom];
        self::assertSame([], $service->getUniqueSuffixes($country, $codes));
        self::assertSame([], $service->getAliases($country, $codes));
        self::assertSame([], $service->getAliases($country, [2 => $custom]));
    }

    /**
     * @return string[][]
     */
    public static function merchantCodeProvider(): array
    {
        return [
            'suffix' => ['DE', 'BAY', 'by'],
            'full code' => ['DE', 'BAY', 'de-By'],
            'legacy code' => ['DE', 'BY', 'bay'],
            'mixed-case legacy name' => ['ES', 'GC', 'las palmas'],
            'trailing space' => ['DE', 'BAY', 'BY '],
            'accent' => ['DE', 'BAY', 'BÝ'],
        ];
    }
}
