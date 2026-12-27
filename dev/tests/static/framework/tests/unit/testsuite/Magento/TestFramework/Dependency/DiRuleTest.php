<?php
/**
 * Copyright 2016 Adobe
 * All Rights Reserved.
 */
namespace Magento\TestFramework\Dependency;

use Magento\TestFramework\Dependency\VirtualType\VirtualTypeMapper;
use PHPUnit\Framework\Attributes\DataProvider;

class DiRuleTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @param string $module
     * @param string $contents
     * @param array $expected
     */
    #[DataProvider('getDependencyInfoDataProvider')]
    public function testGetDependencyInfo($module, $contents, array $expected)
    {
        $diRule = new DiRule(new VirtualTypeMapper([
                    'scope' => [
                        'someVirtualType1' => 'Magento\AnotherModule\Some\Class1',
                        'someVirtualType2' => 'Magento\AnotherModule\Some\Class2'
                    ]
                ]));
        $file = '/some/path/scope/di.xml';
        static::assertEquals($expected, $diRule->getDependencyInfo($module, null, $file, $contents));
    }

    /**
     * @return array
     */
    public static function getDependencyInfoDataProvider()
    {
        return [
            'Di without dependencies' => [
                'Magento\SomeModule',
                self::getFileContent('di_no_dependency.xml'),
                []
            ],
            'Di only in module dependencies' => [
                'Magento\SomeModule',
                self::getFileContent('di_in_module_dependency.xml'),
                []
            ],
            'Di external dependencies' => [
                'Magento\SomeModule',
                self::getFileContent('di_external_dependency.xml'),
                [
                    [
                        'modules' => ['Magento\ExternalModule3'],
                        'type' => RuleInterface::TYPE_SOFT,
                        'source' => 'Magento\ExternalModule3\Some\Another\Class'
                    ],
                    [
                        'modules' => ['Magento\ExternalModule5'],
                        'type' => RuleInterface::TYPE_SOFT,
                        'source' => 'Magento\ExternalModule5\Some\Another\Class'
                    ],
                    [
                        'modules' => ['Magento\ExternalModule6'],
                        'type' => RuleInterface::TYPE_SOFT,
                        'source' => 'Magento\ExternalModule6\Some\Plugin\Class'
                    ],
                    [
                        'modules' => ['Magento\ExternalModule1'],
                        'type' => RuleInterface::TYPE_HARD,
                        'source' => 'Magento\ExternalModule1\Some\Argument1'
                    ],
                    [
                        'modules' => ['Magento\ExternalModule2'],
                        'type' => RuleInterface::TYPE_HARD,
                        'source' => 'Magento\ExternalModule2\Some\Argument2'
                    ],
                    [
                        'modules' => ['Magento\ExternalModule4'],
                        'type' => RuleInterface::TYPE_HARD,
                        'source' => 'Magento\ExternalModule4\Some\Argument3'
                    ]
                ]
            ],
            'DI resolves class constants even in nested array items' => [
                'Magento\SomeModule',
                '<config xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
                . '<type name="Magento\SomeModule\Model\Example"><arguments>'
                . '<argument name="types" xsi:type="array">'
                . '<item name="one" xsi:type="const">\Magento\ExternalModule\Model\Item::TYPE</item>'
                . '<item name="two" xsi:type="const">PHP_VERSION_ID</item>'
                . '<item name="three" xsi:type="const">Magento\SomeModule\Model\Thing::TYPE</item>'
                . '</argument><argument name="option" xsi:type="init_parameter">'
                . 'Magento\Provider\Model\Settings::OPTION</argument></arguments></type></config>',
                [
                    [
                        'modules' => ['Magento\ExternalModule'],
                        'type' => RuleInterface::TYPE_HARD,
                        'source' => 'Magento\ExternalModule\Model\Item',
                    ],
                    [
                        'modules' => ['Magento\Provider'],
                        'type' => RuleInterface::TYPE_HARD,
                        'source' => 'Magento\Provider\Model\Settings',
                    ],
                ],
            ],
            'Di virtual dependencies' => [
                'Magento\SomeModule',
                self::getFileContent('di_virtual_dependency.xml'),
                [
                    [
                        'modules' => ['Magento\AnotherModule'],
                        'type' => RuleInterface::TYPE_HARD,
                        'source' => 'Magento\AnotherModule\Some\Class1',
                    ],
                    [
                        'modules' => ['Magento\AnotherModule'],
                        'type' => RuleInterface::TYPE_HARD,
                        'source' => 'Magento\AnotherModule\Some\Class2',
                    ]
                ]
            ]
        ];
    }

    /**
     * Get content of di file
     *
     * @param string $fileName
     * @return string
     */
    private static function getFileContent($fileName)
    {
        return file_get_contents(__DIR__ . DIRECTORY_SEPARATOR . '_files' . DIRECTORY_SEPARATOR . $fileName);
    }
}
