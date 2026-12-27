<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\PageCache\Test\Unit\Observer;

use Magento\Config\Controller\Adminhtml\System\Config\Save;
use Magento\Framework\Event\Observer;
use Magento\PageCache\Observer\InvalidateCache;
use Magento\PageCache\Observer\InvalidateCacheOnConfigSave;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Extensions can opt in a single path or restore the warning for a core setting.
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
            'extension opt-in' => [['example/group/admin_only'], false],
            'extension opt-out' => [['admin/security/session_lifetime'], true],
            'only a boolean can opt in' => [['example/group/misconfigured'], true],
            'unexpected path data' => [[['path' => 'example/group/admin_only']], true],
            'same section, different field' => [['example/group/visible'], true],
            'once for mixed fields' => [['example/group/admin_only', 'example/group/a', 'example/group/b'], true]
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
        $model = new InvalidateCacheOnConfigSave($delegate, [
            'example/group/admin_only' => true,
            'example/group/misconfigured' => 'false',
            'admin/security/session_lifetime' => false
        ]);
        $model->execute($observer);
    }
}
