<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line

namespace Morozov\PgCompat\Migration;

use Magento\Framework\App\ResourceConnection\ConnectionFactory;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Ddl\Table;

/**
 * The old store. It is only read, and all tables are read as they were at the same moment.
 */
class MysqlSource
{
    /**
     * @var Mysql|null
     */
    private ?Mysql $adapter = null;

    /**
     * @var string
     */
    private string $prefix = '';

    /**
     * @var string
     */
    private string $database = '';

    /**
     * @var array
     */
    private array $activity = [];

    /**
     * @param ConnectionFactory $connectionFactory
     */
    public function __construct(private readonly ConnectionFactory $connectionFactory)
    {
    }

    /**
     * Connect to the old database
     *
     * @param array $config Connection as in env.php
     * @param string $prefix
     * @return void
     */
    public function connect(array $config, string $prefix = ''): void
    {
        $this->adapter = $this->connectionFactory->create(
            ['engine' => 'mysql', 'model' => 'mysql4', 'initStatements' => 'SET NAMES utf8mb4', 'active' => '1'] + $config
        );
        $this->prefix = $prefix;
        $this->database = $config['dbname'];
        $pdo = $this->pdo();
        $pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, true);
        // Zero dates can be read, and times are in UTC as Magento stores them.
        $pdo->exec("SET SESSION sql_mode = '', time_zone = '+00:00'");
        try {
            $pdo->exec('SET SESSION information_schema_stats_expiry = 0');
        } catch (\PDOException) { // phpcs:ignore Magento2.CodeAnalysis.EmptyBlock
            // MariaDB always answers with the current AUTO_INCREMENT.
        }
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
        $this->activity = $this->lastActivity();
    }

    /**
     * For example "MariaDB 11.4 magento".
     *
     * @return string
     */
    public function title(): string
    {
        $version = $this->rows('SELECT VERSION()')[0][0];
        $product = stripos($version, 'mariadb') === false ? 'MySQL' : 'MariaDB';
        return $product . ' ' . preg_replace('/^(\d+\.\d+).*/s', '$1', $version) . ' ' . $this->database;
    }

    /**
     * Whether orders, carts or customers were saved after the copy had started. Ends the reading.
     *
     * @return bool
     */
    public function hasNewActivity(): bool
    {
        $this->pdo()->exec('COMMIT');
        return $this->activity !== $this->lastActivity();
    }

    /**
     * Get the newest orders, carts and customers
     *
     * @return array
     */
    private function lastActivity(): array
    {
        $activity = [];
        foreach (['sales_order', 'quote', 'customer_entity'] as $table) {
            $activity[$table] = $this->rows(
                'SELECT COUNT(*), MAX(entity_id), MAX(updated_at) FROM ' . $this->quoteName($this->prefix . $table)
            )[0];
        }
        return $activity;
    }

    /**
     * Get the tables
     *
     * @return array<string, array{next_id: ?int, rows: int}> By name without the prefix. MySQL only estimates the rows
     */
    public function tables(): array
    {
        $tables = [];
        $rows = $this->rows(
            'SELECT TABLE_NAME, AUTO_INCREMENT, TABLE_ROWS FROM information_schema.TABLES'
            . " WHERE TABLE_TYPE = 'BASE TABLE' AND TABLE_SCHEMA = " . $this->pdo()->quote($this->database)
            . ' ORDER BY TABLE_NAME'
        );
        foreach ($rows as [$name, $nextId, $count]) {
            if ($this->prefix === '' || str_starts_with($name, $this->prefix)) {
                $tables[substr($name, strlen($this->prefix))] = [
                    'next_id' => $nextId === null ? null : (int) $nextId,
                    'rows' => (int) $count,
                ];
            }
        }
        return $tables;
    }

    /**
     * Get the column types of a table
     *
     * @param string $table
     * @return array<string, string> Type by column
     */
    public function columns(string $table): array
    {
        $rows = $this->rows(
            'SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '
            . $this->pdo()->quote($this->database) . ' AND TABLE_NAME = ' . $this->pdo()->quote($this->prefix . $table)
            . ' ORDER BY ORDINAL_POSITION'
        );
        return array_column($rows, 1, 0);
    }

    /**
     * Read the rows of a table
     *
     * @param string $table
     * @param string[] $columns Type by column
     * @return \Generator<int, array>
     */
    public function read(string $table, array $columns): \Generator
    {
        $select = [];
        foreach ($columns as $name => $type) {
            $column = $this->quoteName($name);
            $select[] = match ($type) {
                // Without this MySQL rounds a float to six digits
                'float' => $column . ' + 0e0',
                'bit' => $column . ' + 0',
                default => $column,
            };
        }
        $pdo = $this->pdo();
        $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        try {
            $statement = $pdo->query('SELECT ' . implode(', ', $select) . ' FROM ' . $this->quoteName($this->prefix . $table));
            while ($row = $statement->fetch(\PDO::FETCH_NUM)) {
                yield $row;
            }
            $statement->closeCursor();
        } finally {
            unset($statement);
            $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        }
    }

    /**
     * Get the totals that both databases have to agree on
     *
     * @param string $table
     * @param array[] $columns Postgres type and whether NULL is allowed, by column
     * @return array<int, ?string> See PostgresTarget::totals()
     */
    public function totals(string $table, array $columns): array
    {
        $totals = ['COUNT(*)'];
        foreach ($columns as $name => [$type, $nullable]) {
            $column = $this->quoteName($name);
            $totals[] = match (Totals::kind($type)) {
                Totals::SUM => "SUM($column)",
                Totals::TEXT => "SUM(CHAR_LENGTH(REPLACE($column, CHAR(0 USING utf8mb4), '')))",
                Totals::BYTES => "SUM(LENGTH($column))",
                Totals::DATE => $nullable
                    ? "COUNT(IF(YEAR($column) > 0 AND MONTH($column) > 0 AND DAY($column) > 0, 1, NULL))"
                    : "COUNT($column)",
                default => "COUNT($column)",
            };
        }
        return $this->rows('SELECT ' . implode(', ', $totals) . ' FROM ' . $this->quoteName($this->prefix . $table))[0];
    }

    /**
     * The same table for the new store, also with column types that Magento does not use.
     *
     * @param string $table
     * @param string $newName
     * @return Table
     */
    public function definition(string $table, string $newName): Table
    {
        $name = $this->prefix . $table;
        $definition = $this->adapter->newTable($newName)->setComment($table);
        foreach (array_keys($this->adapter->describeTable($name)) as $column) {
            $options = $this->columnDefinition($table, $column);
            $definition->addColumn($column, $options['type'], $options['length'], $options, $options['comment']);
        }
        foreach ($this->adapter->getIndexList($name) as $index) {
            if ($index['INDEX_TYPE'] !== AdapterInterface::INDEX_TYPE_PRIMARY) {
                $definition->addIndex($index['KEY_NAME'], $index['COLUMNS_LIST'], ['type' => $index['INDEX_TYPE']]);
            }
        }
        foreach ($this->adapter->getForeignKeys($name) as $key) {
            $definition->addForeignKey(
                $key['FK_NAME'],
                $key['COLUMN_NAME'],
                $key['REF_TABLE_NAME'],
                $key['REF_COLUMN_NAME'],
                $key['ON_DELETE'] ?: Table::ACTION_NO_ACTION
            );
        }
        return $definition;
    }

    /**
     * Get the definition of a column
     *
     * @param string $table
     * @param string $column
     * @return array Definition for AdapterInterface::addColumn()
     */
    public function columnDefinition(string $table, string $column): array
    {
        $described = $this->adapter->describeTable($this->prefix . $table)[$column];
        $type = strtok(strtolower($described['DATA_TYPE']), '( ');
        $length = $described['LENGTH'];
        [$type, $length] = match (true) {
            in_array($type, ['enum', 'set'], true) => [Table::TYPE_TEXT, 255],
            in_array($type, ['char', 'varchar'], true) => [Table::TYPE_TEXT, $length],
            in_array($type, ['tinytext', 'text', 'mediumtext', 'longtext', 'json'], true) => [Table::TYPE_TEXT, '64k'],
            $type === 'time' => [Table::TYPE_TEXT, 20],
            in_array($type, ['tinyint', 'smallint', 'year', 'bool'], true) => [Table::TYPE_SMALLINT, null],
            in_array($type, ['mediumint', 'int'], true) => [Table::TYPE_INTEGER, null],
            in_array($type, ['bigint', 'bit'], true) => [Table::TYPE_BIGINT, null],
            in_array($type, ['decimal', 'numeric'], true) => [Table::TYPE_DECIMAL, null],
            // The type "real" of Postgres would round it
            $type === 'double' => [Table::TYPE_DECIMAL, '40,15'],
            $type === 'float' => [Table::TYPE_FLOAT, null],
            in_array($type, ['date', 'datetime', 'timestamp'], true) => [$type, null],
            str_contains($type, 'blob'), str_contains($type, 'binary') => [Table::TYPE_BLOB, null],
            default => throw new \InvalidArgumentException("Unknown column type $type in $column"),
        };
        $default = $described['DEFAULT'];
        if ($default !== null && preg_match('/^current_timestamp/i', $default)) {
            $default = Table::TIMESTAMP_INIT;
        }
        return [
            'type' => $type,
            'length' => $length,
            'comment' => $column,
            'nullable' => (bool) $described['NULLABLE'],
            'identity' => (bool) $described['IDENTITY'],
            'primary' => (bool) $described['PRIMARY'],
            'unsigned' => (bool) $described['UNSIGNED'],
            'precision' => $described['PRECISION'],
            'scale' => $described['SCALE'],
        ] + ($default === null || str_starts_with($default, "b'") ? [] : ['default' => $default]);
    }

    /**
     * Get the views that are updated on schedule
     *
     * @return string[] Lists of changes of the indexers that work on schedule
     */
    public function scheduledViews(): array
    {
        return array_column(
            $this->rows('SELECT view_id FROM ' . $this->quoteName($this->prefix . 'mview_state') . " WHERE mode = 'enabled'"),
            0
        );
    }

    /**
     * Read all rows of a query
     *
     * @param string $sql
     * @return array
     */
    private function rows(string $sql): array
    {
        return $this->pdo()->query($sql)->fetchAll(\PDO::FETCH_NUM);
    }

    /**
     * Quote a name
     *
     * @param string $name
     * @return string
     */
    private function quoteName(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    /**
     * Get the PDO connection
     *
     * @return \PDO
     */
    private function pdo(): \PDO
    {
        return $this->adapter->getConnection();
    }
}
