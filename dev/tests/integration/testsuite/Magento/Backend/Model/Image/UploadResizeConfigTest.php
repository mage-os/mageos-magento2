<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backend\Model\Image;

use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Checks the default limits for images uploaded in the admin.
 */
#[AppArea('adminhtml')]
class UploadResizeConfigTest extends TestCase
{
    public function testDefaultLimits(): void
    {
        $config = Bootstrap::getObjectManager()->get(UploadResizeConfigInterface::class);

        $this->assertTrue($config->isResizeEnabled());
        $this->assertSame(3840, $config->getMaxWidth());
        $this->assertSame(3840, $config->getMaxHeight());
    }
}
