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
use Magento\PageCache\Model\App\AfterResponse;
use Magento\PageCache\Model\Cache\SoftPurgeInterface;
use Magento\PageCache\Model\Cache\SoftRefresh;
use Magento\PageCache\Model\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class SoftRefreshTest extends TestCase
{
    private const TYPES = ['layout', 'full_page', 'layout', 'disabled', 'unknown'];

    /** @var string[] */
    private array $calls = [];

    /** @var (bool|\Exception)[] Results of the soft purges */
    private array $purges = [];

    /** @var \Closure|null */
    private ?\Closure $afterResponse = null;

    public function testCleansTheOtherTypesBeforeThePagesAreMarked(): void
    {
        $this->assertTrue($this->create()->refresh(self::TYPES));
        $this->assertSame(['clean layout', 'clean block_html', 'mark layout,block_html'], $this->calls);
        $this->assertNull($this->afterResponse);
    }

    public function testVarnishIsPurgedAgainForRequestsThatWereRunning(): void
    {
        $this->purges = [true, true];
        $this->assertTrue($this->create(Config::VARNISH)->refresh(self::TYPES));
        $this->assertSame(['clean layout', 'clean block_html', 'purge'], $this->calls);

        $this->calls = [];
        ($this->afterResponse)();
        $this->assertSame(['wait 5', 'clean layout', 'clean block_html', 'purge'], $this->calls);
    }

    public function testVarnishWithoutConfirmationStillNeedsARefresh(): void
    {
        $this->purges = [false];
        $this->assertFalse($this->create(Config::VARNISH)->refresh(['layout']));
        $this->assertNull($this->afterResponse);
    }

    /**
     * @param bool|\Exception $result
     */
    #[DataProvider('getFailures')]
    public function testNoticeReturnsIfTheSecondPurgeFails(bool|\Exception $result): void
    {
        $this->purges = [true, $result];
        $this->assertTrue($this->create(Config::VARNISH)->refresh([]));
        ($this->afterResponse)();
        $this->assertSame('invalidate full_page', end($this->calls));
    }

    /**
     * @return array
     */
    public static function getFailures(): array
    {
        return ['not confirmed' => [false], 'exception' => [new \RuntimeException('Cache server is down')]];
    }

    /**
     * @param int $type
     * @param bool $isCacheEnabled
     * @param bool $isAvailable
     * @param bool $hasPurge
     */
    #[DataProvider('getUnavailable')]
    public function testChangesNothingIfNotAvailable(
        int $type,
        bool $isCacheEnabled,
        bool $isAvailable,
        bool $hasPurge = true
    ): void {
        $this->assertFalse($this->create($type, $isCacheEnabled, $isAvailable, $hasPurge)->refresh(['layout']));
        $this->assertSame([], $this->calls);
    }

    /**
     * @return array
     */
    public static function getUnavailable(): array
    {
        return [
            'Varnish without a purge module' => [Config::VARNISH, true, true, false],
            'page cache disabled' => [Config::BUILT_IN, false, true],
            'Varnish, page cache disabled' => [Config::VARNISH, false, true],
            'turned off or no PHP-FPM' => [Config::BUILT_IN, true, false],
            'Varnish, turned off or no PHP-FPM' => [Config::VARNISH, true, false],
        ];
    }

    /**
     * @param int $type
     * @param bool $isCacheEnabled
     * @param bool $isAvailable
     * @param bool $hasPurge
     * @return SoftRefresh
     */
    private function create(
        int $type = Config::BUILT_IN,
        bool $isCacheEnabled = true,
        bool $isAvailable = true,
        bool $hasPurge = true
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
        $typeList->method('invalidate')->willReturnCallback(function (string $type): void {
            $this->calls[] = 'invalidate ' . $type;
        });
        $state = $this->createStub(StateInterface::class);
        $state->method('isEnabled')->willReturnCallback(static fn (string $type): bool => $type !== 'disabled');
        $afterResponse = $this->createStub(AfterResponse::class);
        $afterResponse->method('run')->willReturnCallback(function (\Closure $callback): void {
            $this->afterResponse = $callback;
        });
        $afterResponse->method('wait')->willReturnCallback(function (int $seconds): void {
            $this->calls[] = 'wait ' . $seconds;
        });
        $softPurge = $this->createStub(SoftPurgeInterface::class);
        $softPurge->method('purge')->willReturnCallback(function (): bool {
            $this->calls[] = 'purge';
            $result = array_shift($this->purges);
            return $result instanceof \Exception ? throw $result : $result;
        });
        return new SoftRefresh(
            $config,
            $generations,
            $typeList,
            $state,
            $afterResponse,
            $this->createStub(LoggerInterface::class),
            $hasPurge ? $softPurge : null
        );
    }
}
