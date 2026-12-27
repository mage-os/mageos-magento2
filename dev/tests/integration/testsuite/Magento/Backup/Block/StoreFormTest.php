<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backup\Block;

use Magento\Backend\Block\System\Store\Delete;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Backup support remains available when the layout passes its own block data.
 */
class StoreFormTest extends TestCase
{
    #[AppIsolation(true)]
    #[AppArea('adminhtml')]
    public function testDeleteFormWithLayoutData(): void
    {
        $layout = Bootstrap::getObjectManager()->create(LayoutInterface::class);
        $container = $layout->createBlock(Delete::class, '', ['data' => ['custom_attribute' => 'example']]);
        self::assertInstanceOf(Delete\Form::class, $container->getChildBlock('form'));
    }
}
