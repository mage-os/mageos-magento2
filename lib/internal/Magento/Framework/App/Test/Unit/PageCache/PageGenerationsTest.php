<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\App\Test\Unit\PageCache;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\PageCache\PageGenerations;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\PageCache\Model\Cache\Type;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PageGenerationsTest extends TestCase
{
    /** @var string|false Entry in the shared cache */
    private $entry = false;

    /** @var int */
    private int $time = 1000000;

    /** @var bool */
    private bool $enabled = true;

    /** @var bool */
    private bool $locked = false;

    /** @var bool */
    private bool $isLockServerDown = false;

    /** @var string[] */
    private array $cleaned = [];

    /** @var Type&MockObject */
    private Type $cache;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->cache = $this->createMock(Type::class);
        $this->cache->method('load')->willReturnCallback(fn () => $this->entry);
        $this->cache->method('save')->willReturnCallback(function (string $data): bool {
            $this->entry = $data;
            return true;
        });
    }

    public function testOffLeavesPagesAloneAndDropsMarkedOnes(): void
    {
        $this->enabled = false;
        $this->cache->expects($this->never())->method('load');
        $this->cache->expects($this->never())->method('save');
        $generations = $this->create();

        $this->assertSame('', $generations->getCurrent());
        $this->assertSame(PageGenerations::FRESH, $generations->getStatus(''));
        $this->assertSame(PageGenerations::EXPIRED, $generations->getStatus('from-before'));
        $this->assertFalse($generations->markOutdated(['block_html']));
    }

    public function testNotAvailableWithoutPhpFpm(): void
    {
        $this->assertFalse($this->create(false)->isEnabled());
        $this->assertFalse($this->create(false)->markOutdated());
        $this->assertTrue($this->create()->isEnabled());
    }

    public function testPagesWithoutGenerationAreRebuilt(): void
    {
        $generations = $this->create();
        $current = $generations->getCurrent();

        $this->assertNotSame('', $current);
        $this->assertSame($current, $this->create()->getCurrent());
        $this->assertSame(PageGenerations::FRESH, $generations->getStatus($current));
        $this->assertSame(PageGenerations::EXPIRED, $generations->getStatus(''));
    }

    public function testOutdatedPagesAreDeliveredForFiveMinutesAtMost(): void
    {
        $page = $this->create()->getCurrent();
        $this->time += 1000;
        $this->assertTrue($this->create()->markOutdated());

        $this->assertSame(PageGenerations::OUTDATED, $this->getStatus($page));
        $this->time += 299;
        $this->assertSame(PageGenerations::OUTDATED, $this->getStatus($page));
        $this->time++;
        $this->assertSame(PageGenerations::EXPIRED, $this->getStatus($page));
    }

    public function testFurtherChangesDoNotExtendTheLimit(): void
    {
        $first = $this->create()->getCurrent();
        $this->create()->markOutdated();
        $second = $this->create()->getCurrent();
        $this->time += 200;
        $this->create()->markOutdated();

        $this->assertSame(PageGenerations::OUTDATED, $this->getStatus($first));
        $this->assertSame(PageGenerations::OUTDATED, $this->getStatus($second));
        $this->time += 100;
        $this->create()->markOutdated();
        $this->assertSame(PageGenerations::EXPIRED, $this->getStatus($first));
        $this->assertSame(PageGenerations::OUTDATED, $this->getStatus($second));
        $this->time += 200;
        $this->assertSame(PageGenerations::EXPIRED, $this->getStatus($second));
    }

    public function testManyChangesKeepTheEntrySmall(): void
    {
        $page = $this->create()->getCurrent();
        for ($i = 0; $i < 150; $i++) {
            $this->create()->markOutdated();
        }

        $this->assertCount(100, json_decode($this->entry, true)['generations']);
        $this->assertSame(PageGenerations::EXPIRED, $this->getStatus($page));
    }

    public function testLostEntryNeverMakesOutdatedPagesFresh(): void
    {
        $page = $this->create()->getCurrent();
        $this->create()->markOutdated();
        $this->entry = false;

        $this->assertSame(PageGenerations::EXPIRED, $this->getStatus($page));
    }

    public function testCacheTypesAreCleanedAgainForRequestsThatWereRunning(): void
    {
        $this->create()->getCurrent();
        $this->create()->markOutdated(['block_html']);
        $this->time += 3;
        $this->create()->markOutdated(['block_html', 'layout']);

        $generations = $this->create();
        $early = $generations->getCurrent();
        $this->assertFalse($generations->isSettled());
        $this->assertSame(PageGenerations::FRESH, $generations->getStatus($early));
        $this->time += 4;
        $this->create()->getCurrent();
        $this->assertSame([], $this->cleaned);

        $this->time++;
        $this->locked = true;
        $this->assertSame($early, $generations->getCurrent());
        $this->assertSame([], $this->cleaned);

        $this->locked = false;
        $this->assertNotSame($early, $generations->getCurrent());
        $this->assertTrue($generations->isSettled());
        $this->assertSame(['block_html', 'layout'], $this->cleaned);
        $this->assertSame(PageGenerations::OUTDATED, $generations->getStatus($early));

        $this->create()->getCurrent();
        $this->assertCount(2, $this->cleaned);
    }

    public function testCachedPagesDoNotNeedTheLockServer(): void
    {
        $this->create()->getCurrent();
        $this->create()->markOutdated(['block_html']);
        $this->time += 5;
        $this->isLockServerDown = true;
        $generations = $this->create();
        $this->assertSame(PageGenerations::FRESH, $generations->getStatus($generations->getCurrent()));
        $this->assertFalse($generations->isSettled());

        $this->isLockServerDown = false;
        $generations->getCurrent();
        $this->assertTrue($generations->isSettled());
    }

    public function testEntryIsRenewedBeforeTheCacheDropsIt(): void
    {
        $page = $this->create()->getCurrent();
        $entry = $this->entry;
        $this->time += 86399;
        $this->create()->getCurrent();
        $this->assertSame($entry, $this->entry);

        $this->time++;
        $this->assertSame($page, $this->create()->getCurrent());
        $this->assertNotSame($entry, $this->entry);
    }

    /**
     * Read the state like a new request
     *
     * @param string $page
     * @return string
     */
    private function getStatus(string $page): string
    {
        $generations = $this->create();
        $generations->getCurrent();
        return $generations->getStatus($page);
    }

    /**
     * @param bool $canFinishRequest
     * @return PageGenerations
     */
    private function create(bool $canFinishRequest = true): PageGenerations
    {
        $config = $this->createMock(DeploymentConfig::class);
        $config->method('get')->with('cache/soft_refresh')->willReturnCallback(fn () => $this->enabled);
        $typeList = $this->createMock(TypeListInterface::class);
        $typeList->method('cleanType')->willReturnCallback(function (string $type): void {
            $this->cleaned[] = $type;
        });
        $lockManager = $this->createMock(LockManagerInterface::class);
        $lockManager->method('lock')->willReturnCallback(
            fn () => $this->isLockServerDown ? throw new \RuntimeException('Connection refused') : !$this->locked
        );

        $clock = fn (): int => $this->time;
        return new class (
            $this->cache,
            $config,
            new Json(),
            $typeList,
            $lockManager,
            $clock,
            $canFinishRequest
        ) extends PageGenerations {
            /**
             * @param Type $cache
             * @param DeploymentConfig $config
             * @param Json $serializer
             * @param TypeListInterface $typeList
             * @param LockManagerInterface $lockManager
             * @param \Closure $clock
             * @param bool $available
             */
            public function __construct(
                Type $cache,
                DeploymentConfig $config,
                Json $serializer,
                TypeListInterface $typeList,
                LockManagerInterface $lockManager,
                private readonly \Closure $clock,
                private readonly bool $available
            ) {
                parent::__construct($cache, $config, $serializer, $typeList, $lockManager);
            }

            /**
             * @inheritDoc
             */
            protected function getTime(): int
            {
                return ($this->clock)();
            }

            /**
             * @inheritDoc
             */
            protected function canFinishRequest(): bool
            {
                return $this->available;
            }
        };
    }
}
