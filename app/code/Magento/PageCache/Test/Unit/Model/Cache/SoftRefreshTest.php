<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\PageCache\Test\Unit\Model\Cache;

use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\PageCache\PageGenerations;
use Magento\PageCache\Model\Cache\SoftRefresh;
use Magento\PageCache\Model\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SoftRefreshTest extends TestCase
{
    /** @var string[] */
    private array $calls = [];

    public function testCleansTheOtherTypesBeforeThePagesAreMarked(): void
    {
        $this->assertTrue(
            $this->create()->refresh(['layout', 'full_page', 'layout', 'disabled', 'unknown'])
        );
        $this->assertSame(['clean layout', 'clean block_html', 'mark layout,block_html'], $this->calls);
    }

    /**
     * @param int $type
     * @param bool $isCacheEnabled
     * @param bool $isAvailable
     */
    #[DataProvider('getUnavailable')]
    public function testChangesNothingIfNotAvailable(int $type, bool $isCacheEnabled, bool $isAvailable): void
    {
        $this->assertFalse($this->create($type, $isCacheEnabled, $isAvailable)->refresh(['layout']));
        $this->assertSame([], $this->calls);
    }

    /**
     * @return array
     */
    public static function getUnavailable(): array
    {
        return [
            'Varnish' => [Config::VARNISH, true, true],
            'page cache disabled' => [Config::BUILT_IN, false, true],
            'turned off or no PHP-FPM' => [Config::BUILT_IN, true, false],
        ];
    }

    /**
     * @param int $type
     * @param bool $isCacheEnabled
     * @param bool $isAvailable
     * @return SoftRefresh
     */
    private function create(
        int $type = Config::BUILT_IN,
        bool $isCacheEnabled = true,
        bool $isAvailable = true
    ): SoftRefresh {
        $config = $this->createStub(Config::class);
        $config->method('getType')->willReturn($type);
        $config->method('isEnabled')->willReturn($isCacheEnabled);
        $generations = $this->createStub(PageGenerations::class);
        $generations->method('isEnabled')->willReturn($isAvailable);
        $generations->method('markOutdated')->willReturnCallback(function (array $types): bool {
            $this->calls[] = 'mark ' . implode(',', $types);
            return true;
        });
        $typeList = $this->createStub(TypeListInterface::class);
        $typeList->method('getTypeLabels')->willReturn(
            ['full_page' => 'Page Cache', 'block_html' => 'Blocks', 'layout' => 'Layouts', 'disabled' => 'Disabled']
        );
        $typeList->method('cleanType')->willReturnCallback(function (string $type): void {
            $this->calls[] = 'clean ' . $type;
        });
        $state = $this->createStub(StateInterface::class);
        $state->method('isEnabled')->willReturnCallback(static fn (string $type): bool => $type !== 'disabled');
        return new SoftRefresh($config, $generations, $typeList, $state);
    }
}
