<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Migration;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\DirectoryList;

/**
 * Tells tables and columns of Magento itself from those of third-party modules. Core has to be moved without an error.
 */
class CoreSchema
{
    private const CORE_MODULE = '/^(?:Magento|MageOS|Morozov)_/';

    /** Tables that core creates without db_schema.xml */
    private const OTHER_TABLES = ['flag', 'setup_module', 'patch_list'];

    /** One table for each store and kind of document */
    private const SEQUENCE = '/^sequence_(?:order|invoice|creditmemo|shipment|rma_item)_\d+$/';

    /** @var array<string, array<string, true>>|null */
    private ?array $columns = null;

    /**
     * @param ComponentRegistrarInterface $componentRegistrar
     * @param DirectoryList $directoryList
     */
    public function __construct(
        private readonly ComponentRegistrarInterface $componentRegistrar,
        private readonly DirectoryList $directoryList
    ) {
    }

    /**
     * Check whether the store declares a table
     *
     * @param string $table
     * @return bool
     */
    public function hasTable(string $table): bool
    {
        return isset($this->columns()[$table])
            || in_array($table, self::OTHER_TABLES, true)
            || preg_match(self::SEQUENCE, $table);
    }

    /**
     * Check whether the store declares a column
     *
     * @param string $table
     * @param string $column
     * @return bool
     */
    public function hasColumn(string $table, string $column): bool
    {
        return isset($this->columns()[$table][strtolower($column)]) || preg_match(self::SEQUENCE, $table);
    }

    /**
     * Read the declared columns of all tables
     *
     * @return array<string, array<string, true>> Columns by table
     */
    private function columns(): array
    {
        if ($this->columns !== null) {
            return $this->columns;
        }
        $files = [$this->directoryList->getPath('app') . '/etc/db_schema.xml'];
        foreach ($this->componentRegistrar->getPaths(ComponentRegistrar::MODULE) as $module => $path) {
            if (preg_match(self::CORE_MODULE, $module)) {
                $files[] = $path . '/etc/db_schema.xml';
            }
        }
        $this->columns = [];
        foreach (array_filter($files, 'is_file') as $file) {
            foreach (simplexml_load_file($file)->table as $table) {
                $name = (string) $table['name'];
                $this->columns[$name] ??= [];
                foreach ($table->column as $column) {
                    $this->columns[$name][strtolower((string) $column['name'])] = true;
                }
            }
        }
        return $this->columns;
    }
}
