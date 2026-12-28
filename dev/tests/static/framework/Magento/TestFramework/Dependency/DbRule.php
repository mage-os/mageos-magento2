<?php
/**
 * Rule for searching DB dependency
 *
 * Copyright 2013 Adobe
 * All Rights Reserved.
 */
namespace Magento\TestFramework\Dependency;

/**
 * Class to get DB dependencies information
 */
class DbRule implements \Magento\TestFramework\Dependency\RuleInterface
{
    /**
     * Map of tables and modules
     *
     * @var array
     */
    protected $_moduleTableMap;

    /**
     * Constructor
     *
     * @param array $tables
     */
    public function __construct(array $tables)
    {
        $this->_moduleTableMap = $tables;
    }

    /**
     * Gets alien dependencies information for current module by analyzing file's contents
     *
     * @param string $currentModule
     * @param string $fileType
     * @param string $file
     * @param string $contents
     * @return array
     */
    public function getDependencyInfo($currentModule, $fileType, $file, &$contents)
    {
        if ('php' !== $fileType) {
            return [];
        }

        $dependenciesInfo = [];
        $unKnowTables = [];
        $resourceModel = str_contains($file, '/ResourceModel/');
        $checkUnknownTables = preg_match('#/(Setup|Resource|Query)/#', $file);
        $pattern = '~(?:(?<variable>\$\w+)\s*=\s*\$this)?->getTable(?:Name)?\(\s*[\'"](?<table>[^\'"]+)[\'"]\s*\)'
            . '(?<guard>\s*;\s*if\s*\(\s*!\$this->getConnection\(\)->isTableExists\(\k<variable>\)\s*\)'
            . '\s*\{\s*return(?:\s+\$this)?;\s*\})?~i';
        preg_match_all($pattern, $contents, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        if ($resourceModel) {
            $init = '~->_init\(\s*[\'"](?<table>\w+)[\'"]\s*,\s*[\'"]\w+[\'"]~';
            preg_match_all($init, $contents, $initializers, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            $matches = array_merge($matches, $initializers);
        }
        foreach ($matches as $match) {
            [$table, $offset] = $match['table'];
            if (!isset($this->_moduleTableMap[$table])) {
                // Resource models also use dynamically generated tables without a declarative owner.
                $temporary = str_ends_with($table, '_tmp')
                    && ($this->_moduleTableMap[substr($table, 0, -4)] ?? null) === $currentModule;
                if ($checkUnknownTables && !$temporary) {
                    $unKnowTables[$file][$table] = $table;
                }
                continue;
            }
            $owner = $this->_moduleTableMap[$table];
            if (strcasecmp($currentModule, $owner) !== 0) {
                $optional = !empty($match['guard'][0])
                    || $this->hasModuleGuard(substr($contents, 0, $offset), $owner);
                $dependenciesInfo[] = [
                    'modules' => [$owner],
                    'type' => $optional ? RuleInterface::TYPE_SOFT : RuleInterface::TYPE_HARD,
                    'source' => $table,
                ];
            }
        }
        foreach ($unKnowTables as $tables) {
            foreach ($tables as $table) {
                $dependenciesInfo[] = ['modules' => ['Unknown'], 'source' => $table];
            }
        }
        return $dependenciesInfo;
    }

    /**
     * Accept only an early return for the owning module in the same straight-line block.
     *
     * @param string $beforeQuery
     * @param string $owner
     * @return bool
     */
    private function hasModuleGuard(string $beforeQuery, string $owner): bool
    {
        $module = preg_quote(str_replace('\\', '_', $owner), '~');
        $pattern = '~\bif\s*\(\s*!\$(?:this->)?moduleManager->isEnabled\(\s*[\'"]' . $module
            . '[\'"]\s*\)\s*\)\s*\{\s*return(?:\s+(?:\$this|false|\[\]))?;\s*\}[^{}]*\z~';

        return (bool)preg_match($pattern, $beforeQuery);
    }
}
