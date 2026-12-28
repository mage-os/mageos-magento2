<?php
/**
 * Scan source code for incorrect or undeclared modules dependencies
 *
 * Copyright 2013 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Test\Integrity;

use Magento\Framework\Data\Graph;
use PHPUnit\Framework\TestCase;

/**
 * Detect any cycle in the Composer requirements of core modules.
 */
class CircularDependencyTest extends TestCase
{
    public function testNoNewCircularDependencies(): void
    {
        $requiredModules = $this->getRequiredModules();
        if (!$requiredModules) {
            $this->markTestSkipped('The core modules are not in app/code.');
        }

        $cycles = $this->findCycles($requiredModules);
        self::assertEmpty($cycles, "Circular dependencies in module composer.json files\n" . implode("\n", $cycles));
    }

    /**
     * A common dependency is fine. A return path or a self-reference is a cycle.
     */
    public function testDetectsReturnPaths(): void
    {
        $graph = ['A' => ['B', 'C'], 'B' => ['C'], 'C' => [], 'D' => []];
        self::assertSame([], $this->findCycles($graph));

        $graph['C'][] = 'A';
        $graph['D'][] = 'D';
        $cycles = $this->findCycles($graph);
        self::assertContains('A -> B -> C -> A', $cycles);
        self::assertContains('A -> C -> A', $cycles);
        self::assertContains('D -> D', $cycles);
    }

    /**
     * Report a path back to the requiring module for each edge that closes a cycle.
     *
     * @param array<string, string[]> $requiredModules
     * @return string[]
     */
    private function findCycles(array $requiredModules): array
    {
        $cycles = [];
        $relations = [];
        foreach ($requiredModules as $module => $dependencies) {
            foreach ($dependencies as $dependency) {
                if ($module === $dependency) {
                    $cycles[] = $module . ' -> ' . $module;
                    continue;
                }
                $relations[] = [$module, $dependency];
            }
        }
        $graph = new Graph(array_keys($requiredModules), $relations);
        $paths = [];
        foreach ($relations as [$module, $dependency]) {
            $paths[$dependency] ??= $graph->findPathsToReachableNodes($dependency);
            if (isset($paths[$dependency][$module])) {
                $cycles[] = $module . ' -> ' . implode(' -> ', $paths[$dependency][$module]);
            }
        }
        return $cycles;
    }

    /**
     * Read which core modules each core module requires
     *
     * @return array<string, string[]> Package names, keyed by the package name of the requiring module
     */
    private function getRequiredModules(): array
    {
        $required = [];
        foreach (glob(BP . '/app/code/Magento/*/composer.json') as $file) {
            $package = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            $required[$package['name']] = array_keys($package['require'] ?? []);
        }

        return array_map(
            static fn (array $packages): array => array_values(array_intersect($packages, array_keys($required))),
            $required
        );
    }
}
