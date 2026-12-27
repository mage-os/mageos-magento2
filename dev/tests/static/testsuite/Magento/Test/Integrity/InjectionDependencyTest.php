<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Test\Integrity;

use Magento\Framework\Pricing\Adjustment\Collection as AdjustmentCollection;
use Magento\Test\Integrity\Dependency\CoreModuleGraph;
use Magento\TestFramework\Dependency\MovedClasses;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * Removing an optional contributor must leave required constructor arrays resolvable.
 */
class InjectionDependencyTest extends TestCase
{
    /**
     * Catalog registers the default price info implementation, which constructs this framework collection
     * even if neither Tax nor Weee contributes a price adjustment.
     */
    private const FRAMEWORK_CONSUMERS = [
        AdjustmentCollection::class => 'Magento\\Catalog',
    ];

    public function testRequiredArrayArgumentsHaveAProvider(): void
    {
        $graph = new CoreModuleGraph();
        $directories = $graph->getDirectories();
        if (!$directories) {
            self::markTestSkipped('The core modules are not in app/code.');
        }

        $moved = new MovedClasses();
        $errors = [];
        foreach ($this->getArrayProviders($directories) as $class => $arguments) {
            $parts = explode('\\', $moved->getOwnerName($class));
            $owner = self::FRAMEWORK_CONSUMERS[$class] ?? implode('\\', array_slice($parts, 0, 2));
            if (!isset($directories[$owner]) || !class_exists($class)) {
                continue;
            }

            $installed = $graph->getInstalledWith($owner);
            $constructor = (new ReflectionClass($class))->getConstructor();
            foreach ($constructor?->getParameters() ?? [] as $parameter) {
                $name = $parameter->getName();
                $type = $parameter->getType();
                if (!isset($arguments[$name]) || $parameter->isOptional()
                    || !$type instanceof ReflectionNamedType || $type->getName() !== 'array'
                    || array_intersect($installed, $arguments[$name]['global'] ?? [])
                ) {
                    continue;
                }
                foreach ($arguments[$name] as $area => $providers) {
                    if (!array_intersect($installed, $providers)) {
                        $errors[] = "$area $class::\$$name is only supplied by " . implode(', ', $providers);
                    }
                }
            }
        }
        self::assertSame([], $errors, implode("\n", $errors));
    }

    /**
     * @param array<string, string> $directories
     * @return array<string, array<string, array<string, string[]>>>
     */
    private function getArrayProviders(array $directories): array
    {
        $providers = [];
        foreach ($directories as $module => $directory) {
            $files = [...glob($directory . '/etc/di.xml'), ...glob($directory . '/etc/*/di.xml')];
            foreach ($files as $file) {
                $area = basename(dirname($file));
                $area = $area === 'etc' ? 'global' : $area;
                foreach (simplexml_load_file($file)->type as $type) {
                    $class = ltrim((string)$type['name'], '\\');
                    foreach ($type->xpath('arguments/argument[@xsi:type="array"]') as $argument) {
                        $providers[$class][(string)$argument['name']][$area][] = $module;
                    }
                }
            }
        }
        return $providers;
    }
}
