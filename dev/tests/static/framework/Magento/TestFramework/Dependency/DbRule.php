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
        if ('php' !== $fileType || !preg_match('#.*/(Setup|Resource|ResourceModel|Query)/.*\.php$#', $file)) {
            return [];
        }

        $dependenciesInfo = [];
        $unKnowTables = [];
        $resourceModel = str_contains($file, '/ResourceModel/');
        $pattern = '~(?:(?<variable>\$\w+)\s*=\s*\$this)?->getTable(?:Name)?\(\s*[\'"](?<table>[^\'"]+)[\'"]\s*\)'
            . '(?<guard>\s*;\s*if\s*\(\s*!\$this->getConnection\(\)->isTableExists\(\k<variable>\)\s*\)'
            . '\s*\{\s*return(?:\s+\$this)?;\s*\})?~i';
        preg_match_all($pattern, $contents, $matches, PREG_SET_ORDER);
        if ($resourceModel) {
            $init = '~->_init\(\s*[\'"](?<table>\w+)[\'"]\s*,\s*[\'"]\w+[\'"]~';
            preg_match_all($init, $contents, $initializers, PREG_SET_ORDER);
            $matches = array_merge($matches, $initializers);
        }
        foreach ($matches as $match) {
            $table = $match['table'];
            if (!isset($this->_moduleTableMap[$table])) {
                // Resource models also use dynamically generated tables without a declarative owner.
                $temporary = str_ends_with($table, '_tmp')
                    && ($this->_moduleTableMap[substr($table, 0, -4)] ?? null) === $currentModule;
                if (!$resourceModel && !$temporary) {
                    $unKnowTables[$file][$table] = $table;
                }
                continue;
            }
            if (strtolower($currentModule) !== strtolower($this->_moduleTableMap[$table])) {
                $dependenciesInfo[] = [
                    'modules' => [$this->_moduleTableMap[$table]],
                    'type' => empty($match['guard']) ? RuleInterface::TYPE_HARD : RuleInterface::TYPE_SOFT,
                    'source' => $table,
                ];
            }
        }
        foreach ($unKnowTables as $tables) {
            foreach ($tables as $table) {
                $dependenciesInfo[] = [
                    'modules' => ['Unknown'],
                    'type' => RuleInterface::TYPE_HARD,
                    'source' => $table
                ];
            }
        }
        return $dependenciesInfo;
    }
}
