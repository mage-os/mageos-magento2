<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line
// phpcs:disable Magento2.SQL.RawQuery -- the SQL itself is the purpose of this class

namespace Morozov\PgCompat\DB\Setup;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Setup\Declaration\Schema\Db\DbSchemaReaderInterface;
use Magento\Framework\Setup\Declaration\Schema\Db\DefinitionAggregator;
use Magento\Framework\Setup\Declaration\Schema\Dto\Constraint;
use Morozov\PgCompat\DB\Dialect\CaseInsensitiveColumns;
use Morozov\PgCompat\DB\Dialect\KeyEnding;
use Morozov\PgCompat\DB\Dialect\OnUpdateTimestamp;
use Morozov\PgCompat\DB\Dialect\TypeMapper;
use Morozov\PgCompat\DB\Introspection\ForeignKeyQuery;
use Morozov\PgCompat\DB\Dialect\TextSearchIndex;

class DbSchemaReader implements DbSchemaReaderInterface
{
    /**
     * @param ResourceConnection $resourceConnection
     * @param DefinitionAggregator $definitionAggregator
     * @param TypeMapper $types
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly DefinitionAggregator $definitionAggregator,
        private readonly TypeMapper $types
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getTableOptions($tableName, $resource)
    {
        return [
            'engine' => 'innodb',
            'comment' => '',
            'collation' => 'utf8mb4_general_ci',
            'charset' => 'utf8mb4',
        ];
    }

    /**
     * @inheritdoc
     */
    public function readColumns($tableName, $resource)
    {
        $adapter = $this->resourceConnection->getConnection($resource);
        $schema = $this->schema($resource);
        $sql = "
            SELECT
                a.attname AS name,
                pg_get_expr(d.adbin, d.adrelid) AS default_value,
                format_type(a.atttypid, a.atttypmod) AS complete_type,
                t.typname AS pg_type,
                NOT a.attnotnull AS nullable,
                col_description(a.attrelid, a.attnum) AS comment,
                a.attidentity AS identity,
                a.attnum
            FROM pg_attribute a
            JOIN pg_class c ON a.attrelid = c.oid
            JOIN pg_namespace n ON c.relnamespace = n.oid
            JOIN pg_type t ON a.atttypid = t.oid
            LEFT JOIN pg_attrdef d ON d.adrelid = c.oid AND d.adnum = a.attnum
            WHERE a.attnum > 0
              AND NOT a.attisdropped
              AND c.relname = {$adapter->quote($tableName)}
              AND n.nspname = {$adapter->quote($schema)}
            ORDER BY a.attnum
        ";
        $updatedAutomatically = $adapter->fetchCol(OnUpdateTimestamp::columnsQuery($tableName));
        $columns = [];
        foreach ($adapter->fetchAll($sql) as $row) {
            $mapped = $this->mapColumn($row);
            if (in_array($row['name'], $updatedAutomatically, true)) {
                $mapped['extra'] = 'on update CURRENT_TIMESTAMP';
            }
            $column = $this->definitionAggregator->fromDefinition($mapped);
            $columns[$column['name']] = $column;
        }
        return $columns;
    }

    /**
     * @inheritdoc
     */
    public function readIndexes($tableName, $resource)
    {
        $indexes = [];
        foreach ($this->fetchIndexes($tableName, $resource, false) as $indexDefinition) {
            $indexDefinition['type'] = 'index';
            $index = $this->definitionAggregator->fromDefinition($indexDefinition);
            if (!isset($indexes[$index['name']])) {
                $indexes[$index['name']] = [];
            }
            $indexes[$index['name']] = array_replace_recursive($indexes[$index['name']], $index);
        }
        return $indexes;
    }

    /**
     * @inheritdoc
     */
    public function readReferences($tableName, $resource)
    {
        $adapter = $this->resourceConnection->getConnection($resource);
        $schema = $this->schema($resource);
        $sql = ForeignKeyQuery::sql($adapter->quote($tableName), $adapter->quote($schema));
        $create = 'CREATE TABLE `' . $tableName . '` (id int';
        foreach ($adapter->fetchAll($sql) as $row) {
            $onDelete = strtoupper($row['delete_rule'] ?? 'NO ACTION');
            $create .= sprintf(
                ', CONSTRAINT `%s` FOREIGN KEY (`%s`) REFERENCES `%s` (`%s`) ON DELETE %s',
                $row['constraint_name'],
                $row['column_name'],
                $row['foreign_table'],
                $row['foreign_column'],
                $onDelete
            );
        }
        $create .= ')';
        return $this->definitionAggregator->fromDefinition([
            'Create Table' => $create,
            'type' => 'reference',
        ]);
    }

    /**
     * @inheritdoc
     */
    public function readConstraints($tableName, $resource)
    {
        $constraints = [];
        foreach ($this->fetchIndexes($tableName, $resource, true) as $constraintDefinition) {
            $constraintDefinition['type'] = Constraint::TYPE;
            $constraint = $this->definitionAggregator->fromDefinition($constraintDefinition);
            if (!isset($constraints[$constraint['name']])) {
                $constraints[$constraint['name']] = [];
            }
            $constraints[$constraint['name']] = array_replace_recursive($constraints[$constraint['name']], $constraint);
        }
        return $constraints;
    }

    /**
     * @inheritdoc
     */
    public function readTables($resource)
    {
        $adapter = $this->resourceConnection->getConnection($resource);
        $schema = $this->schema($resource);
        return $adapter->fetchCol(
            "SELECT tablename FROM pg_tables WHERE schemaname = {$adapter->quote($schema)}"
        );
    }

    /**
     * Read the indexes of a table
     *
     * @param string $tableName
     * @param string $resource
     * @param bool $uniqueOnly
     * @return array
     */
    private function fetchIndexes(string $tableName, string $resource, bool $uniqueOnly): array
    {
        $adapter = $this->resourceConnection->getConnection($resource);
        $schema = $this->schema($resource);
        $isTextSearch = TextSearchIndex::detectSql();
        $indexedColumn = TextSearchIndex::columnNameSql();
        // Columns of the primary key that the module added to an index of a list table are not declared.
        $added = KeyEnding::countSql('i.oid');
        $sql = "
            SELECT
                i.relname AS \"Key_name\",
                ix.indisunique AS \"is_unique\",
                ix.indisprimary AS \"is_primary\",
                COALESCE(a.attname, {$indexedColumn}) AS \"Column_name\",
                CASE WHEN {$isTextSearch} THEN 'FULLTEXT' ELSE 'BTREE' END AS \"Index_type\"
            FROM pg_class t
            JOIN pg_namespace n ON n.oid = t.relnamespace
            JOIN pg_index ix ON t.oid = ix.indrelid
            JOIN pg_class i ON i.oid = ix.indexrelid
            JOIN LATERAL unnest(ix.indkey) WITH ORDINALITY AS k(attnum, ord) ON true
            LEFT JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = NULLIF(k.attnum, 0)
            WHERE t.relkind = 'r'
              AND t.relname = {$adapter->quote($tableName)}
              AND n.nspname = {$adapter->quote($schema)}
              AND (k.attnum > 0 OR {$isTextSearch})
              AND k.ord <= ix.indnatts - {$added}
            ORDER BY i.relname, k.ord
        ";
        $rows = [];
        foreach ($adapter->fetchAll($sql) as $row) {
            $isPrimary = $row['is_primary'] === true || $row['is_primary'] === 't' || $row['is_primary'] === '1';
            $isUnique = $row['is_unique'] === true || $row['is_unique'] === 't' || $row['is_unique'] === '1';
            if ($uniqueOnly && !$isUnique) {
                continue;
            }
            if (!$uniqueOnly && $isUnique) {
                continue;
            }
            $row['Key_name'] = $isPrimary ? 'PRIMARY' : $row['Key_name'];
            $row['Non_unique'] = $isUnique ? 0 : 1;
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * Turn a Postgres column into the array that core expects
     *
     * @param array $row
     * @return array
     */
    private function mapColumn(array $row): array
    {
        $pgType = strtolower((string) $row['pg_type']);
        $complete = strtolower((string) $row['complete_type']);
        if ($pgType === 'citext') {
            $pgType = 'varchar';
            $complete = CaseInsensitiveColumns::declaredType($row['comment'] ?? null);
        }
        [$type, $definition] = $this->types->toMagentoType($pgType, $complete);
        $identity = ($row['identity'] ?? '') !== '' && ($row['identity'] ?? '') !== ' ';
        if (!$identity && is_string($row['default_value'] ?? null) && str_starts_with($row['default_value'], 'nextval(')) {
            $identity = true;
        }
        $default = TypeMapper::declaredDefault($row['default_value']);
        if (is_string($default) && preg_match("/^'(.*)'::/", $default, $m)) {
            $default = $m[1];
        }
        if (is_string($default) && str_starts_with($default, 'nextval(')) {
            $default = null;
        }
        return [
            'name' => $row['name'],
            'default' => $default,
            'type' => $type,
            'nullable' => (bool) $row['nullable'],
            'definition' => $definition,
            'extra' => $identity ? 'auto_increment' : '',
            'comment' => $row['comment'],
            'charset' => null,
            'collation' => null,
        ];
    }

    /**
     * Get the schema
     *
     * @param string $resource
     * @return string
     */
    private function schema(string $resource): string
    {
        return 'public';
    }
}
