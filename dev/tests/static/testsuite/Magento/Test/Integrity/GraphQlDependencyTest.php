<?php
/**
 * Copyright 2020 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\Test\Integrity;

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Utility\AggregateInvoker;
use Magento\Framework\App\Utility\Files;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Exception\LocalizedException;
use Magento\Test\Integrity\Dependency\GraphQlSchemaDependencyProvider;
use Magento\TestFramework\Inspection\Exception as InspectionException;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

class GraphQlDependencyTest extends TestCase
{
    /**
     * @var GraphQlSchemaDependencyProvider
     */
    private $dependencyProvider;

    /**
     * Sets up data
     *
     * @throws InspectionException
     */
    protected function setUp(): void
    {
        $root = BP;
        $rootJson = $this->readJsonFile($root . '/composer.json', true);
        if (preg_match('/magento\/project-*/', $rootJson['name']) == 1) {
            // The Dependency test is skipped for vendor/magento build
            self::markTestSkipped(
                'MAGETWO-43654: The build is running from vendor/magento. DependencyTest is skipped.'
            );
        }
        $objectManager = Bootstrap::create(BP, $_SERVER)->getObjectManager();
        $this->dependencyProvider = $objectManager->create(GraphQlSchemaDependencyProvider::class);
    }

    public function testReadsUnmergedTypesAndResolvers(): void
    {
        $schemas = [
            'Magento\Core' => 'type Query {} type Item { id: ID } input Filter { name: String }',
            'Magento\Shared' => 'interface Product @typeResolver(class: "Magento\\\\Shared\\\\Model\\\\Type") '
                . '{ sku: String } interface Visible { name: String }',
            'Magento\Extra' => 'interface Product { quantity: Int } type Bundle implements Product, Visible {} '
                . 'type Query { find(filter: [Filter!]): [Item!] '
                . '@resolver(class: "Magento\\\\Other\\\\Model\\\\Item") }',
        ];
        $dependencies = $this->dependencyProvider->getSchemaDependencies($schemas);
        self::assertEqualsCanonicalizing(
            ['Magento\Core', 'Magento\Shared', 'Magento\Other'],
            $dependencies['Magento\Extra']
        );
        self::assertSame([], $dependencies['Magento\Shared']);
    }

    public function testMissingTypeDoesNotPassAsBuiltIn(): void
    {
        $dependencies = $this->dependencyProvider->getSchemaDependencies([
            'Magento\Example' => 'type Query { find(id: ID!): [Missing!] }',
        ]);
        self::assertSame(['Unknown GraphQL type Missing'], $dependencies['Magento\Example']);
    }

    /**
     * @throws LocalizedException
     */
    public function testUndeclaredDependencies()
    {
        $invoker = new AggregateInvoker($this);
        $invoker(
        /**
         * Check undeclared modules dependencies for specified file
         *
         * @param string $fileType
         * @param string $file
         * @throws LocalizedException
         * @throws InspectionException
         * @throws AssertionFailedError
         */
            function ($file) {
                $componentRegistrar = new ComponentRegistrar();
                $foundModuleName = '';
                foreach ($componentRegistrar->getPaths(ComponentRegistrar::MODULE) as $moduleName => $moduleDir) {
                    if (strpos($file, $moduleDir . '/') !== false) {
                        $foundModuleName = str_replace('_', '\\', $moduleName);
                        break;
                    }
                }
                if (empty($foundModuleName)) {
                    return;
                }

                $undeclaredDependency = $this->dependencyProvider->getUndeclaredModuleDependencies($foundModuleName);

                $result = [];
                foreach ($undeclaredDependency as $name => $modules) {
                    $modules = array_unique($modules);
                    $result[] = $this->getErrorMessage($name) . "\n" . implode("\t\n", $modules) . "\n";
                }
                if (!empty($result)) {
                    $this->fail(
                        'Module ' . $moduleName . ' has undeclared dependencies: ' . "\n" . implode("\t\n", $result)
                    );
                }
            },
            $this->prepareFiles(Files::init()->getDbSchemaFiles('schema.graphqls'))
        );
    }

    /**
     * Convert file list to data provider structure.
     *
     * @param string[] $files
     * @return array
     */
    private function prepareFiles(array $files): array
    {
        $result = [];
        foreach ($files as $relativePath => $file) {
            $absolutePath = reset($file);
            $result[$relativePath] = [$absolutePath];
        }
        return $result;
    }

    /**
     * Retrieve error message for dependency.
     *
     * @param string $id
     * @return string
     */
    private function getErrorMessage(string $id): string
    {
        return sprintf('%s requires the following module providers:', $id);
    }

    /**
     * Read data from json file.
     *
     * @param string $file
     * @return mixed
     * @throws InspectionException
     */
    private function readJsonFile(string $file, bool $asArray = false)
    {
        $decodedJson = json_decode(file_get_contents($file), $asArray);
        if (null == $decodedJson) {
            throw new InspectionException("Invalid Json: $file");
        }

        return $decodedJson;
    }
}
