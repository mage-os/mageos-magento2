<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\TestFramework\Dependency;

use Magento\Framework\Component\ComponentRegistrar;

/**
 * Finds the owner of classes that moved to another module and kept their name
 *
 * The rules derive the module from the class name. That is wrong for these classes: they are in
 * BackwardCompatibility/<old module>/ of the module that owns them now.
 */
class MovedClasses
{
    private const DIRECTORY = 'BackwardCompatibility';

    /**
     * Class names in the owner's namespace, keyed by class name
     *
     * @var array<string, string>|null
     */
    private ?array $ownerNames;

    /**
     * @param array|null $ownerNames
     */
    public function __construct(?array $ownerNames = null)
    {
        $this->ownerNames = $ownerNames;
    }

    /**
     * Replace the names of moved classes, so the rules attribute them to their owner
     *
     * @param string $contents
     * @param string $file
     * @return string
     */
    public function useOwnerNames(string $contents, string $file): string
    {
        if (str_ends_with($file, '.php')) {
            // A namespace can have the same name as a class that moved to another module.
            $contents = preg_replace('~\bnamespace\s+[\w\\\\]+\s*;~', '', $contents, 1);
        }

        return preg_replace_callback(
            '~\b[A-Z]\w*(?:\\\\\w+){2,}~',
            fn (array $match): string => $this->getOwnerName($match[0]),
            $contents
        );
    }

    /**
     * Get the class name in the namespace of the module that owns the class
     *
     * @param string $className
     * @return string
     */
    public function getOwnerName(string $className): string
    {
        $this->ownerNames ??= $this->findMovedClasses();
        $sourceClass = preg_replace('~(?:Factory|\\\\Proxy|\\\\Interceptor)$~', '', $className);

        if (isset($this->ownerNames[$className]) || isset($this->ownerNames[$sourceClass])) {
            return $this->ownerNames[$className] ?? $this->ownerNames[$sourceClass];
        }
        // Extension attributes are generated from the data interface, which may have moved too.
        $dataInterface = preg_replace('~Extension(?:Interface)?$~', 'Interface', $sourceClass);
        return $this->ownerNames[$dataInterface] ?? $className;
    }

    /**
     * Find the moved classes of all modules
     *
     * @return array<string, string>
     */
    private function findMovedClasses(): array
    {
        $ownerNames = [];
        $modules = (new ComponentRegistrar())->getPaths(ComponentRegistrar::MODULE);
        foreach ($modules as $moduleName => $moduleDir) {
            $directory = $moduleDir . '/' . self::DIRECTORY;
            if (!is_dir($directory)) {
                continue;
            }
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $path = substr($file->getPathname(), strlen($directory) + 1, -strlen('.php'));
                [$original, $relative] = explode('/', $path, 2);
                $vendor = strstr($moduleName, '_', true);
                $class = $vendor . '\\' . str_replace('/', '\\', $path);
                $ownerNames[$class] = str_replace('_', '\\', $moduleName) . '\\' . self::DIRECTORY
                    . '\\' . str_replace('/', '\\', $path);

                // An explicit factory belongs to its own module even when its product has moved.
                $source = $modules[$vendor . '_' . $original] ?? null;
                if ($source && is_file($source . '/' . $relative . 'Factory.php')) {
                    $ownerNames[$class . 'Factory'] = $class . 'Factory';
                }
            }
        }

        return $ownerNames;
    }
}
