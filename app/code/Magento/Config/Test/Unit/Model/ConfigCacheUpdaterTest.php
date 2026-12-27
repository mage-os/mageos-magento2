<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Config\Test\Unit\Model;

use Magento\Config\Model\ConfigCacheUpdater;
use Magento\Framework\App\Cache\Tag\Resolver;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ValueInterface;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Indexer\CacheContext;
use Magento\Framework\Indexer\CacheContextFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Extensions can declare a single path as independent, or restore the warning for a core setting.
 */
class ConfigCacheUpdaterTest extends TestCase
{
    /** @var string[][] */
    private array $purged = [];

    /**
     * @param array $paths
     * @param bool $expected
     */
    #[DataProvider('changedPaths')]
    public function testIndependentPaths(array $paths, bool $expected): void
    {
        self::assertSame($expected, $this->createUpdater(false)->isIndependent($paths));
    }

    /**
     * @param array $paths
     * @param bool $isIndependent
     */
    #[DataProvider('changedPaths')]
    public function testRefreshIsOnlyRequestedForOtherPaths(array $paths, bool $isIndependent): void
    {
        $this->createUpdater(!$isIndependent)->update($paths);
        self::assertSame([], $this->purged);
    }

    /**
     * @return array
     */
    public static function changedPaths(): array
    {
        return [
            'no change' => [[], true],
            'extension opt-in' => [['example/group/admin_only'], true],
            'extension opt-out' => [['admin/security/session_lifetime'], false],
            'only a boolean can opt in' => [['example/group/misconfigured'], false],
            'unexpected path data' => [[['path' => 'example/group/admin_only']], false],
            'same section, different field' => [['example/group/visible'], false],
            'mixed fields' => [['example/group/admin_only', 'example/group/a', 'example/group/b'], false]
        ];
    }

    /**
     * Every submitted setting may have changed if the save has failed.
     */
    public function testFailedSave(): void
    {
        $this->createUpdater(true)->update(null, ['example/group/admin_only' => ['tag_1']]);
        self::assertSame([['tag_1']], $this->purged);
    }

    /**
     * One event covers all changed settings. Unchanged settings must not purge anything.
     */
    public function testPurgeTagsOfChangedPathsOnce(): void
    {
        $updater = $this->createUpdater(false);
        $tags = $updater->getTags([
            'example/group/admin_only' => $this->createValue(['tag_1', 'tag_2']),
            'example/group/also_admin_only' => $this->createValue(['tag_2', 'tag_3']),
            'example/group/untagged' => $this->createValue([]),
            'example/group/unchanged' => $this->createValue(['tag_4'])
        ]);
        self::assertArrayNotHasKey('example/group/untagged', $tags);

        $updater->update(['example/group/admin_only', 'example/group/also_admin_only'], $tags);
        self::assertSame([['tag_1', 'tag_2', 'tag_3']], $this->purged);
    }

    /**
     * @param string[] $tags
     * @return ValueInterface
     */
    private function createValue(array $tags): ValueInterface
    {
        $value = $this->createStubForIntersectionOfInterfaces([ValueInterface::class, IdentityInterface::class]);
        $value->method('getIdentities')->willReturn($tags);
        return $value;
    }

    /**
     * @param bool $expectRefresh
     * @return ConfigCacheUpdater
     */
    private function createUpdater(bool $expectRefresh): ConfigCacheUpdater
    {
        $types = $this->createMock(TypeListInterface::class);
        $types->expects($expectRefresh ? self::once() : self::never())->method('invalidate')->with('config');
        $resolver = $this->createStub(Resolver::class);
        $resolver->method('getTags')
            ->willReturnCallback(static fn (IdentityInterface $value) => $value->getIdentities());
        $contextFactory = $this->createStub(CacheContextFactory::class);
        $contextFactory->method('create')->willReturnCallback(static fn () => new CacheContext());
        $events = $this->createStub(ManagerInterface::class);
        $events->method('dispatch')->willReturnCallback(function (string $name, array $data): void {
            self::assertSame('clean_cache_by_tags', $name);
            $this->purged[] = $data['object']->getIdentities();
        });

        return new ConfigCacheUpdater($types, $resolver, $contextFactory, $events, [
            'example/group/admin_only' => true,
            'example/group/also_admin_only' => true,
            'example/group/misconfigured' => 'false',
            'admin/security/session_lifetime' => false
        ]);
    }
}
