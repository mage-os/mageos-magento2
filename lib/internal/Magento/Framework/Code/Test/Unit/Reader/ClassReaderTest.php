<?php
/**
 * Copyright 2019 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Code\Test\Unit\Reader;

use Magento\Framework\Code\Reader\ClassReader;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/_files/ClassesForArgumentsReader.php';

class ClassReaderTest extends TestCase
{

    /**
     * @var ClassReader $model
     */
    private $model;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->model = new ClassReader();
    }

    /**
     * Get constructor test
     *
     * @param array $testData     * @throws \ReflectionException
     */
    #[DataProvider('getTestData')]
    public function testGetConstructor(array $testData)
    {
        $this->assertEquals(
            $testData,
            $this->model->getConstructor('FirstClassForParentCall')
        );
    }

    /**
     * Ensure that if we have cached class then returns this class
     */
    public function testGetParents()
    {
        $model = new ClassReader();
        $this->assertEquals([0 => 'FirstClassForParentCall'], $model->getParents('ThirdClassForParentCall'));
        $reflection = new \ReflectionClass(ClassReader::class);
        $expectedClass = $reflection->getProperty('parentsCache');
        $this->assertEquals(
            $expectedClass->getValue($model)['ThirdClassForParentCall'],
            $model->getParents('ThirdClassForParentCall')
        );
    }

    public function testMissingOptionalProviderUsesNullDefault(): void
    {
        $type = \Magento\Framework\Code\Test\Unit\Generator\_files\OptionalDependencySample::class;
        self::assertSame([['service', null, false, null, false]], $this->model->getConstructor($type));
    }

    public function testKnownOptionalProviderStillResolves(): void
    {
        $object = new class {
            public function __construct(
                #[\Magento\Framework\ObjectManager\Attribute\OptionalDependency] ?\stdClass $service = null
            ) {
            }
        };
        self::assertSame(
            [['service', \stdClass::class, false, null, false]],
            $this->model->getConstructor($object::class)
        );
    }

    public function testOptionalMarkerDoesNotHideMissingRequiredArgument(): void
    {
        $object = new class (null) {
            public function __construct(
                #[\Magento\Framework\ObjectManager\Attribute\OptionalDependency] ?\MissingProvider\Service $service
            ) {
            }
        };
        $this->expectException(\ReflectionException::class);
        $this->model->getConstructor($object::class);
    }

    /**
     * Check that while processing nonexistent argument of constructor exception message contains original class name
     */
    public function testGetConstructorWithNonexistentDependency()
    {
        $testClass = new class {
            private $arg;

            // phpstan:ignore
            public function __construct(?\NonexistentDependency $arg = null)
            {
                $this->arg = $arg;
            }
        };

        $className = get_class($testClass);
        $this->expectException(\ReflectionException::class);
        $this->expectExceptionMessage($className);
        $this->model->getConstructor($className);
    }

    /**
     * Data provider
     *
     * @return array
     */
    public static function getTestData()
    {
        return
            [
                [
                    [
                        0 => [
                            0 => 'stdClassObject',
                            1 => 'stdClass',
                            2 => true,
                            3 => null,
                            4 => false,
                        ],
                        1 => [
                            0 => 'runeTimeException',
                            1 => 'ClassExtendsDefaultPhpType',
                            2 => true,
                            3 => null,
                            4 => false
                        ],
                        2 => [
                            0 => 'arrayVariable',
                            1 => null,
                            2 => false,
                            3 => [
                                'key' => 'value',
                            ],
                            4 => false
                        ]
                    ]
                ]
            ];
    }
}
