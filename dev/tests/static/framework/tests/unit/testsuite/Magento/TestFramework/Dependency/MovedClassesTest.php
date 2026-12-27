<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\TestFramework\Dependency;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MovedClassesTest extends TestCase
{
    /**
     * @param string $contents
     * @param string $expected
     */
    #[DataProvider('contentsDataProvider')]
    public function testUseOwnerNames(string $contents, string $expected): void
    {
        $movedClasses = new MovedClasses([
            'Magento\Old\Api\Data\ItemInterface' => 'Magento\Owner\BackwardCompatibility\Old\Api\Data\ItemInterface',
            'Magento\Old\Model\Moved' => 'Magento\Owner\BackwardCompatibility\Old\Model\Moved',
        ]);

        $this->assertSame($expected, $movedClasses->useOwnerNames($contents, '/app/code/Magento/Other/Model/A.php'));
    }

    /**
     * @return array<string, string[]>
     */
    public static function contentsDataProvider(): array
    {
        return [
            'namespace sharing a name with a moved class' => [
                '<?php namespace Magento\Old\Model\Moved; class Options {}',
                '<?php  class Options {}',
            ],
            'moved class' => [
                'new \Magento\Old\Model\Moved();',
                'new \Magento\Owner\BackwardCompatibility\Old\Model\Moved();',
            ],
            'generated class of a moved class' => [
                'use Magento\Old\Model\MovedFactory;',
                'use Magento\Owner\BackwardCompatibility\Old\Model\Moved;',
            ],
            'generated extension attributes interface' => [
                'use Magento\Old\Api\Data\ItemExtensionInterface;',
                'use Magento\Owner\BackwardCompatibility\Old\Api\Data\ItemInterface;',
            ],
            'generated extension attributes factory' => [
                'use Magento\Old\Api\Data\ItemExtensionFactory;',
                'use Magento\Owner\BackwardCompatibility\Old\Api\Data\ItemInterface;',
            ],
            'layout block' => [
                '<block class="Magento\Old\Model\Moved" name="moved"/>',
                '<block class="Magento\Owner\BackwardCompatibility\Old\Model\Moved" name="moved"/>',
            ],
            'class with a longer name' => [
                'use Magento\Old\Model\Moved\Other; use Magento\Old\Model\MovedOther;',
                'use Magento\Old\Model\Moved\Other; use Magento\Old\Model\MovedOther;',
            ],
        ];
    }

    /**
     * The namespace of a moved class names the old module, but that is no dependency
     */
    public function testIgnoresTheNamespaceOfAMovedClass(): void
    {
        $contents = '<?php namespace Magento\Old\Model; class Moved extends \Magento\Old\Model\Base {}';

        $this->assertSame(
            '<?php  class Moved extends \Magento\Old\Model\Base {}',
            (new MovedClasses([]))->useOwnerNames(
                $contents,
                '/app/code/Magento/Owner/BackwardCompatibility/Old/Model/Moved.php'
            )
        );
    }
}
