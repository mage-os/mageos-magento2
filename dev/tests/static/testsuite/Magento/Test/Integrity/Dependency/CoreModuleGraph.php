<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Test\Integrity\Dependency;

use Magento\Framework\Data\Graph;

/**
 * Core modules guaranteed to be installed together by Composer, including indirect requirements.
 */
class CoreModuleGraph
{
    /** @var array<string, string> */
    private array $directories = [];

    /**
     * @var Graph
     */
    private Graph $graph;

    public function __construct()
    {
        $dependencies = new DependencyProvider();
        $relations = [];
        foreach (glob(BP . '/app/code/Magento/*/composer.json') as $manifest) {
            $directory = dirname($manifest);
            $name = (string)simplexml_load_file($directory . '/etc/module.xml')->module['name'];
            $this->directories[str_replace('_', '\\', $name)] = $directory;
        }
        foreach ($this->directories as $module => $directory) {
            $requires = $dependencies->getDeclaredDependencies(
                $module,
                DependencyProvider::TYPE_HARD,
                DependencyProvider::MAP_TYPE_DECLARED
            );
            foreach ($requires as $dependency) {
                if (isset($this->directories[$dependency]) && $dependency !== $module) {
                    $relations[] = [$module, $dependency];
                }
            }
        }
        $this->graph = new Graph(array_keys($this->directories), $relations);
    }

    /**
     * @return array<string, string> Module directories indexed by namespace
     */
    public function getDirectories(): array
    {
        return $this->directories;
    }

    /**
     * @param string $module
     * @return string[] The module itself and all required modules
     */
    public function getInstalledWith(string $module): array
    {
        return array_keys($this->graph->findPathsToReachableNodes($module));
    }
}
