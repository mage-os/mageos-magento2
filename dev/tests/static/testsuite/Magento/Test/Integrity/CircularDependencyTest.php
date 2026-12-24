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
 * Keeps new circular dependencies out of the composer.json files of the core modules
 *
 * The <sequence> in module.xml needs no test, because the module list loader rejects cycles there.
 */
class CircularDependencyTest extends TestCase
{
    /**
     * Fails for each required module that depends on the requiring module, unless the pair is already known
     */
    public function testNoNewCircularDependencies(): void
    {
        $requiredModules = $this->getRequiredModules();
        if (!$requiredModules) {
            $this->markTestSkipped('The core modules are not in app/code.');
        }

        $relations = [];
        foreach ($requiredModules as $module => $dependencies) {
            foreach ($dependencies as $dependency) {
                $relations[] = [$module, $dependency];
            }
        }
        $graph = new Graph(array_keys($requiredModules), $relations);

        $knownDependencies = include __DIR__ . '/_files/circular_dependency_test/known_dependencies.php';
        $errors = [];
        foreach ($requiredModules as $module => $dependencies) {
            foreach (array_diff($dependencies, $knownDependencies[$module] ?? []) as $dependency) {
                $pathBack = $graph->findPathsToReachableNodes($dependency)[$module] ?? null;
                if ($pathBack) {
                    $errors[] = sprintf('%s -> %s', $module, implode(' -> ', $pathBack));
                }
            }
        }

        $this->assertEmpty(
            $errors,
            "New circular dependencies between modules. One new requirement in composer.json can close several\n"
            . "cycles. If it points to a more basic module, such as Magento_Ui, an older requirement causes the\n"
            . "cycle: add the new one to _files/circular_dependency_test/known_dependencies.php. Otherwise remove\n"
            . "it or turn it around.\n"
            . implode("\n", $errors)
        );
    }

    /**
     * Fails for known dependencies that are gone, because they could come back unnoticed
     */
    public function testKnownDependenciesAreStillRequired(): void
    {
        $requiredModules = $this->getRequiredModules();
        if (!$requiredModules) {
            $this->markTestSkipped('The core modules are not in app/code.');
        }

        $errors = [];
        $knownDependencies = include __DIR__ . '/_files/circular_dependency_test/known_dependencies.php';
        foreach ($knownDependencies as $module => $dependencies) {
            foreach (array_diff($dependencies, $requiredModules[$module] ?? []) as $dependency) {
                $errors[] = sprintf('%s -> %s', $module, $dependency);
            }
        }

        $this->assertEmpty(
            $errors,
            "These modules no longer require each other. Remove the entries from\n"
            . "_files/circular_dependency_test/known_dependencies.php, so they can't come back:\n"
            . implode("\n", $errors)
        );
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
