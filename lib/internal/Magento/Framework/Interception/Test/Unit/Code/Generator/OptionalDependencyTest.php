<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Interception\Test\Unit\Code\Generator;

use Magento\Framework\Code\Generator\Io;
use Magento\Framework\Code\Test\Unit\Generator\_files\OptionalDependencySample;
use Magento\Framework\Interception\Code\Generator\Interceptor;
use Magento\Framework\ObjectManager\Attribute\OptionalDependency;
use PHPUnit\Framework\TestCase;

/**
 * Ensure that an absent extension cannot prevent a compatible interceptor from being generated.
 */
class OptionalDependencyTest extends TestCase
{
    public function testParameterTypesAndAttributesArePreserved(): void
    {
        $io = $this->createMock(Io::class);
        $generator = $this->getMockBuilder(Interceptor::class)
            ->onlyMethods(['_validateData'])
            ->setConstructorArgs([
                OptionalDependencySample::class,
                OptionalDependencySample::class . '\\Interceptor',
                $io
            ])
            ->getMock();
        $generator->method('_validateData')->willReturn(true);
        $io->method('generateResultFileName')->willReturn('optional_interceptor.php');
        $io->expects(self::once())->method('writeResultFile')->with(
            'optional_interceptor.php',
            self::callback(static function (string $code): bool {
                $marker = '#[\\' . OptionalDependency::class . '] ';
                self::assertStringContainsString($marker . '?\\MissingProvider\\Service $service = null', $code);
                self::assertStringContainsString($marker . '\\MissingProvider\\Model $model', $code);
                return true;
            })
        );
        self::assertSame('optional_interceptor.php', $generator->generate());
    }
}
