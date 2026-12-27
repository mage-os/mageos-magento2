<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Test\Integrity;

use Magento\Framework\Data\Graph;
use PHPUnit\Framework\TestCase;

/**
 * Check core load order independently of hard Composer requirements.
 */
class ModuleSequenceDependencyTest extends TestCase
{
    public function testCoreSequenceReferences(): void
    {
        $modules = $this->getSequences();
        $errors = [];
        foreach ($modules as $module => $sequence) {
            $seen = [];
            foreach ($sequence as $target) {
                if ($module === $target) {
                    $errors[] = "$module orders itself after itself";
                } elseif (isset($seen[$target])) {
                    $errors[] = "$module lists $target more than once";
                } elseif (str_starts_with($target, 'Magento_') && !isset($modules[$target])) {
                    $errors[] = "$module lists unknown core module $target";
                }
                $seen[$target] = true;
            }
        }
        self::assertSame([], $errors, implode("\n", $errors));
    }

    public function testCoreSequenceIsAcyclic(): void
    {
        $graph = $this->getGraph();
        $cycle = $graph->findCycle();
        self::assertEmpty($cycle, 'Circular module sequence ' . implode(' -> ', $cycle));
    }

    /**
     * The winner of a preference or plugin replacement must not depend on unrelated installed modules.
     */
    public function testOverridesHaveAnExplicitLoadOrder(): void
    {
        $graph = $this->getGraph();
        $overrides = [];
        $files = array_merge(
            glob(BP . '/app/code/Magento/*/etc/di.xml'),
            glob(BP . '/app/code/Magento/*/etc/*/di.xml')
        );
        foreach ($files as $file) {
            $directory = strstr($file, '/etc/', true);
            if (!is_file($directory . '/composer.json')) {
                continue;
            }
            $module = (string)simplexml_load_file($directory . '/etc/module.xml')->module['name'];
            $area = basename(dirname($file));
            $config = simplexml_load_file($file);
            foreach ($config->preference as $preference) {
                $name = ltrim((string)$preference['for'], '\\');
                $overrides["$area preference $name"][$module] = (string)$preference['type'];
            }
            foreach ($config->xpath('type/plugin[@type]') as $plugin) {
                $parent = $plugin->xpath('..')[0];
                $type = ltrim((string)$parent['name'], '\\');
                $key = "$area plugin $type " . $plugin['name'];
                $overrides[$key][$module] = (string)$plugin['type'];
            }
        }

        $errors = [];
        $paths = [];
        foreach ($overrides as $key => $providers) {
            if (count(array_unique($providers)) < 2) {
                continue;
            }
            foreach ($providers as $module => $type) {
                $paths[$module] ??= $graph->findPathsToReachableNodes($module);
                if (!array_diff_key($providers, $paths[$module])) {
                    continue 2;
                }
            }
            $errors[] = "$key has no explicit winner among " . implode(', ', array_keys($providers));
        }
        self::assertSame([], $errors, implode("\n", $errors));
    }

    /**
     * @return Graph
     */
    private function getGraph(): Graph
    {
        $modules = $this->getSequences();
        $edges = [];
        foreach ($modules as $module => $sequence) {
            foreach ($sequence as $target) {
                if (isset($modules[$target]) && $module !== $target) {
                    $edges[] = [$module, $target];
                }
            }
        }
        return new Graph(array_keys($modules), $edges);
    }

    /**
     * The admin configuration converter assigns sort orders in group declaration order.
     */
    public function testDefaultCronGroupPrecedesAdditionalGroups(): void
    {
        $graph = $this->getGraph();
        foreach (glob(BP . '/app/code/Magento/*/etc/cron_groups.xml') as $file) {
            $directory = dirname($file, 2);
            if (!is_file($directory . '/composer.json')) {
                continue;
            }
            $name = (string)simplexml_load_file(dirname($file) . '/module.xml')->module['name'];
            if ($name !== 'Magento_Cron') {
                self::assertArrayHasKey(
                    'Magento_Cron',
                    $graph->findPathsToReachableNodes($name),
                    "$name must load after the default cron group"
                );
            }
        }
    }

    public function testSearchEngineFallbackOrder(): void
    {
        $modules = $this->getSequences();
        if (!isset($modules['Magento_OpenSearch'], $modules['Magento_Elasticsearch8'])) {
            self::markTestSkipped('Both search adapters must be present.');
        }
        // Both adapters supply EngineResolver::defaultEngine. The OpenSearch default must win in a full install.
        self::assertContains('Magento_Elasticsearch8', $modules['Magento_OpenSearch']);
    }

    /**
     * Read declared names from the core source tree, including disabled modules.
     *
     * @return array<string, string[]>
     */
    private function getSequences(): array
    {
        $result = [];
        foreach (glob(BP . '/app/code/Magento/*/etc/module.xml') as $file) {
            if (!is_file(dirname($file, 2) . '/composer.json')) {
                continue;
            }
            $module = simplexml_load_file($file)->module;
            $name = (string)$module['name'];
            self::assertArrayNotHasKey($name, $result, "Duplicate module declaration in $file");
            $result[$name] = [];
            foreach ($module->xpath('sequence/module') as $dependency) {
                $result[$name][] = (string)$dependency['name'];
            }
        }
        if (!$result) {
            self::markTestSkipped('The core modules are not in app/code.');
        }

        return $result;
    }
}
