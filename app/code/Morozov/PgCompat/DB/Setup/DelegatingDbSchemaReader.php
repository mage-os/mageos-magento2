<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB\Setup;

use Magento\Framework\Setup\Declaration\Schema\Db\DbSchemaReaderInterface;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\DbSchemaReader as MysqlDbSchemaReader;
use Morozov\PgCompat\DB\EngineResolver;

class DelegatingDbSchemaReader implements DbSchemaReaderInterface
{
    /**
     * @param EngineResolver $engine
     * @param DbSchemaReader $postgres
     * @param MysqlDbSchemaReader $mysql
     */
    public function __construct(
        private readonly EngineResolver $engine,
        private readonly DbSchemaReader $postgres,
        private readonly MysqlDbSchemaReader $mysql
    ) {
    }

    /**
     * Get the reader for the current database
     *
     * @return DbSchemaReaderInterface
     */
    private function inner(): DbSchemaReaderInterface
    {
        return $this->engine->isPostgres() ? $this->postgres : $this->mysql;
    }

    /**
     * @inheritdoc
     */
    public function readIndexes($tableName, $resource)
    {
        return $this->inner()->readIndexes($tableName, $resource);
    }

    /**
     * @inheritdoc
     */
    public function readConstraints($tableName, $resource)
    {
        return $this->inner()->readConstraints($tableName, $resource);
    }

    /**
     * @inheritdoc
     */
    public function readColumns($tableName, $resource)
    {
        return $this->inner()->readColumns($tableName, $resource);
    }

    /**
     * @inheritdoc
     */
    public function getTableOptions($tableName, $resource)
    {
        return $this->inner()->getTableOptions($tableName, $resource);
    }

    /**
     * @inheritdoc
     */
    public function readReferences($tableName, $resource)
    {
        return $this->inner()->readReferences($tableName, $resource);
    }

    /**
     * @inheritdoc
     */
    public function readTables($resource)
    {
        return $this->inner()->readTables($resource);
    }
}
