<?php
/**
 * Copyright 2020 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\Test\Integrity\Dependency;

use GraphQL\Language\AST\DirectiveNode;
use GraphQL\Language\AST\NamedTypeNode;
use GraphQL\Language\AST\NodeKind;
use GraphQL\Language\Parser;
use GraphQL\Language\Visitor;
use Magento\TestFramework\Dependency\MovedClasses;

/**
 * Read each module separately. The merged schema has already lost the origin of individual contributions.
 */
class GraphQlSchemaDependencyProvider
{
    /** @var array<string, string[]>|null */
    private ?array $dependencies = null;

    /**
     * @var CoreModuleGraph
     */
    private CoreModuleGraph $graph;

    /**
     * @param DependencyProvider $dependencyProvider
     */
    public function __construct(private DependencyProvider $dependencyProvider)
    {
        $this->graph = new CoreModuleGraph();
    }

    /**
     * @param string $moduleName
     * @return string[]
     */
    public function getDeclaredExistingModuleDependencies(string $moduleName): array
    {
        $declared = $this->dependencyProvider->getDeclaredDependencies(
            $moduleName,
            DependencyProvider::TYPE_HARD,
            DependencyProvider::MAP_TYPE_DECLARED
        );
        return array_values(array_intersect($declared, $this->getDependencies($moduleName)));
    }

    /**
     * Every referenced provider must be installed, even if another provider is already declared.
     *
     * @param string $moduleName
     * @return array<string, string[]>
     */
    public function getUndeclaredModuleDependencies(string $moduleName): array
    {
        $missing = array_diff($this->getDependencies($moduleName), $this->graph->getInstalledWith($moduleName));
        return $missing ? [$moduleName => array_values($missing)] : [];
    }

    /**
     * @param string $module
     * @return string[]
     */
    private function getDependencies(string $module): array
    {
        if ($this->dependencies === null) {
            $schemas = [];
            foreach ($this->graph->getDirectories() as $name => $directory) {
                $file = $directory . '/etc/schema.graphqls';
                if (is_file($file)) {
                    $schemas[$name] = file_get_contents($file);
                }
            }
            $this->dependencies = $this->getSchemaDependencies($schemas);
        }
        return $this->dependencies[$module] ?? [];
    }

    /**
     * Track output and input types, implemented interfaces, and the PHP providers named by directives.
     * Multiple modules may extend one type. For interfaces the type resolver identifies the defining module.
     *
     * @param array<string, string> $schemas
     * @return array<string, string[]>
     */
    public function getSchemaDependencies(array $schemas): array
    {
        $owners = $references = $resolvers = $dependencies = [];
        $moved = new MovedClasses();
        foreach ($schemas as $module => $source) {
            $dependencies[$module] = [];
            if (str_ends_with($module, 'GraphQl') && $module !== 'Magento\GraphQl') {
                $dependencies[$module]['Magento\GraphQl'] = true;
            }
            foreach (Parser::parse($this->normalize($source), ['noLocation' => true])->definitions as $definition) {
                $name = $definition->name->value;
                if ($definition->kind !== NodeKind::DIRECTIVE_DEFINITION) {
                    $owners[$name][$module] = true;
                }
                if ($definition->kind === NodeKind::INTERFACE_TYPE_DEFINITION) {
                    $references[$module][$name] = true;
                }
                Visitor::visit($definition, [
                    NodeKind::NAMED_TYPE => static function (NamedTypeNode $node) use (&$references, $module): void {
                        $references[$module][$node->name->value] = true;
                    },
                    NodeKind::DIRECTIVE => static function (DirectiveNode $node) use (
                        &$resolvers,
                        &$dependencies,
                        $module,
                        $name,
                        $moved
                    ): void {
                        if ($node->name->value === 'typeResolver') {
                            $resolvers[$name] = $module;
                        }
                        foreach ($node->arguments as $argument) {
                            if (!in_array($argument->name->value, ['class', 'cacheIdentity'], true)) {
                                continue;
                            }
                            $class = $moved->getOwnerName(ltrim($argument->value->value, '\\'));
                            $parts = explode('\\', $class);
                            if (count($parts) > 2 && $parts[0] === 'Magento' && $parts[1] !== 'Framework') {
                                $dependencies[$module][$parts[0] . '\\' . $parts[1]] = true;
                            }
                        }
                    },
                ]);
            }
        }
        foreach ($references as $module => $types) {
            foreach (array_keys($types) as $type) {
                $providers = $owners[$type] ?? [];
                $owner = $resolvers[$type] ?? (count($providers) === 1 ? array_key_first($providers) : null);
                if ($owner !== null) {
                    $dependencies[$module][$owner] = true;
                } elseif (!$providers && !in_array($type, ['Int', 'Float', 'String', 'Boolean', 'ID'], true)) {
                    $dependencies[$module]["Unknown GraphQL type $type"] = true;
                }
            }
        }
        foreach ($dependencies as $module => $required) {
            unset($required[$module]);
            $dependencies[$module] = array_keys($required);
        }
        return $dependencies;
    }

    /**
     * Magento permits empty type bodies and comma-separated lists of implemented interfaces.
     *
     * @param string $source
     * @return string
     */
    private function normalize(string $source): string
    {
        return preg_replace_callback(
            '/\bimplements\s+\w+(?:\s*,\s*\w+)+/',
            static fn (array $match): string => str_replace(',', ' & ', $match[0]),
            preg_replace('/\{\s*\}/', '', $source)
        );
    }
}
