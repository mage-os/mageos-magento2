<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\PageCache\Test\Unit\Observer;

use Magento\Config\Controller\Adminhtml\System\Config\Save;
use Magento\Config\Model\ConfigCacheUpdater;
use Magento\Framework\Event\Observer;
use Magento\PageCache\Observer\InvalidateCache;
use Magento\PageCache\Observer\InvalidateCacheOnConfigSave;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The page cache needs a refresh unless every changed setting is known to be safe.
 */
class InvalidateCacheOnConfigSaveTest extends TestCase
{
    /**
     * @param array|null $paths
     * @param bool $invalidate
     */
    #[DataProvider('changedPaths')]
    public function testInvalidation(?array $paths, bool $invalidate): void
    {
        $action = $this->createStub(Save::class);
        $action->method('getChangedPaths')->willReturn($paths);
        $this->assertInvalidation(new Observer(['controller_action' => $action]), $invalidate);
    }

    /**
     * @return array
     */
    public static function changedPaths(): array
    {
        return [
            'failed or unknown save' => [null, true],
            'no change' => [[], false],
            'independent setting' => [['example/group/admin_only'], false],
            'other setting' => [['example/group/visible'], true]
        ];
    }

    /**
     * A replacement controller might not provide a list of changes.
     */
    public function testMissingController(): void
    {
        $this->assertInvalidation(new Observer(), true);
    }

    /**
     * @param Observer $observer
     * @param bool $invalidate
     */
    private function assertInvalidation(Observer $observer, bool $invalidate): void
    {
        $delegate = $this->createMock(InvalidateCache::class);
        $delegate->expects($invalidate ? $this->once() : $this->never())->method('execute')->with($observer);
        $cacheUpdater = $this->createStub(ConfigCacheUpdater::class);
        $cacheUpdater->method('isIndependent')
            ->willReturnCallback(static fn (array $paths) => !array_diff($paths, ['example/group/admin_only']));
        $model = new InvalidateCacheOnConfigSave($delegate, $cacheUpdater);
        $model->execute($observer);
    }
}
