<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Test\Integrity;

use Magento\Framework\App\Utility\Classes;
use PHPUnit\Framework\TestCase;

/**
 * Checks the autoload rules for classes that moved to another module and kept their name
 *
 * The rules are declared twice: in the composer.json of the module, which the installed packages use, and in the root
 * composer.json, which this repository uses. A missing rule is only noticed where the other file applies.
 */
class MovedClassAutoloadTest extends TestCase
{
    /**
     * Each BackwardCompatibility/<old module>/ needs a rule in both files, and each rule needs its directory
     */
    public function testRulesMatchDirectories(): void
    {
        $directories = $moduleRules = $rootRules = [];
        foreach (glob(BP . '/app/code/*/*/BackwardCompatibility/*', GLOB_ONLYDIR) as $directory) {
            $path = substr($directory, strlen(BP . '/')) . '/';
            [, , $vendor, , , $oldModule] = explode('/', $path);
            $directories[] = $vendor . '\\' . $oldModule . '\\ => ' . $path;
        }
        foreach (glob(BP . '/app/code/*/*/composer.json') as $file) {
            $modulePath = substr(dirname($file), strlen(BP . '/')) . '/';
            $moduleRules[] = $this->getRules($file, $modulePath);
        }
        $moduleRules = array_merge(...$moduleRules);
        $rootRules = $this->getRules(BP . '/composer.json', '');

        $this->assertEqualsCanonicalizing($directories, $moduleRules, 'Rules in the composer.json of the modules');
        $this->assertEqualsCanonicalizing($directories, $rootRules, 'Rules in the root composer.json');
    }

    /**
     * A name made from the path of a moved class doesn't exist. Loading it declares the real class a second time.
     */
    public function testClassNamesOfMovedFiles(): void
    {
        $classes = array_keys(Classes::collectModuleClasses());

        $this->assertSame([], preg_grep('/^\w+\\\\\w+\\\\BackwardCompatibility\\\\/', $classes));
        $this->assertContains(\Magento\Customer\Block\Adminhtml\Edit\Tab\View\Wishlist::class, $classes);
    }

    /**
     * Read the PSR-4 rules that point to a BackwardCompatibility directory
     *
     * @param string $file
     * @param string $basePath
     * @return string[]
     */
    private function getRules(string $file, string $basePath): array
    {
        $composer = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $rules = [];
        foreach ($composer['autoload']['psr-4'] ?? [] as $namespace => $paths) {
            foreach ((array)$paths as $path) {
                if (str_contains($path, 'BackwardCompatibility/')) {
                    $rules[] = $namespace . ' => ' . $basePath . $path;
                }
            }
        }

        return $rules;
    }
}
