<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Setup\Test\Unit\Patch;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Setup\Patch\PatchReader;
use PHPUnit\Framework\TestCase;

/**
 * Patch history and third-party prerequisites use the original class name.
 */
class PatchReaderTest extends TestCase
{
    public function testMovedPatchKeepsItsNameAndType(): void
    {
        $registrar = $this->createStub(ComponentRegistrar::class);
        $registrar->method('getPath')->willReturn(__DIR__ . '/_files');

        self::assertSame(
            ['Vendor\Original\Setup\Patch\Data\ExistingPatch'],
            (new PatchReader($registrar, 'data'))->read('Vendor_Current')
        );
        self::assertSame([], (new PatchReader($registrar, 'schema'))->read('Vendor_Current'));
    }
}
