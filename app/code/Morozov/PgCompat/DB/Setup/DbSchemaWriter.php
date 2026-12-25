<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line
// phpcs:disable Magento2.SQL.RawQuery -- the SQL itself is the purpose of this class

namespace Morozov\PgCompat\DB\Setup;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Setup\Declaration\Schema\Db\DbSchemaWriterInterface;
use Magento\Framework\Setup\Declaration\Schema\Db\Statement;
use Magento\Framework\Setup\Declaration\Schema\Db\StatementAggregator;
use Magento\Framework\Setup\Declaration\Schema\Db\StatementFactory;
use Magento\Framework\Setup\Declaration\Schema\Dto\Column;
use Magento\Framework\Setup\Declaration\Schema\Dto\Constraint;
use Magento\Framework\Setup\Declaration\Schema\Dto\Index;
use Magento\Framework\Setup\Declaration\Schema\Dto\Constraints\Reference;
use Magento\Framework\Setup\Declaration\Schema\DryRunLogger;
use Morozov\PgCompat\DB\Ddl\MysqlToPostgres;
use Morozov\PgCompat\DB\Dialect\OnUpdateTimestamp;

class DbSchemaWriter implements DbSchemaWriterInterface
{
    /**
     * @var mixed
     */
    private $statementDirectives = [
        self::ALTER_TYPE => 'ALTER TABLE %s %s',
        self::CREATE_TYPE => 'CREATE TABLE %s %s',
        self::DROP_TYPE => 'DROP TABLE IF EXISTS %s CASCADE',
    ];

    /**
     * @param ResourceConnection $resourceConnection
     * @param StatementFactory $statementFactory
     * @param DryRunLogger $dryRunLogger
     * @param MysqlToPostgres $translator
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly StatementFactory $statementFactory,
        private readonly DryRunLogger $dryRunLogger,
        private readonly MysqlToPostgres $translator
    ) {
    }

    /**
     * @inheritdoc
     */
    public function createTable($tableName, $resource, array $definition, array $options)
    {
        $tableParts = [];
        $indexSql = [];
        foreach ($definition as $fragment) {
            if ($this->translator->isIndexFragment($fragment)) {
                $createIndex = $this->translator->indexToCreateSql($tableName, $fragment);
                if ($createIndex) {
                    $indexSql[] = $createIndex;
                }
                continue;
            }
            $tableParts[] = $this->translator->translateFragment($fragment, $tableName);
        }

        $sql = sprintf("(\n%s\n)", implode(", \n", $tableParts));
        $statement = $this->statementFactory->create(
            $tableName,
            $tableName,
            self::CREATE_TYPE,
            $sql,
            $resource
        );
        foreach ($indexSql as $indexQuery) {
            $statement->addTrigger(function () use ($resource, $indexQuery) {
                $this->resourceConnection->getConnection($resource)->query($indexQuery);
            });
        }
        foreach ($definition as $fragment) {
            $this->addOnUpdateTimestamp($statement, $tableName, $fragment);
        }
        return $statement;
    }

    /**
     * @inheritdoc
     */
    public function dropTable($tableName, $resource)
    {
        return $this->statementFactory->create(
            $tableName,
            $tableName,
            self::DROP_TYPE,
            '',
            $resource
        );
    }

    /**
     * @inheritdoc
     */
    public function addElement($elementName, $resource, $tableName, $elementDefinition, $elementType)
    {
        $translated = $this->translator->translateFragment($elementDefinition, $tableName);
        if ($elementType === Index::TYPE || $this->translator->isIndexFragment($elementDefinition)) {
            // indexToCreateSql() returns null for index shapes Postgres has no
            // equivalent for (FULLTEXT) - falling back to the raw fragment here would
            // produce a nonsensical statement once execute() wraps it in ALTER TABLE,
            // since it's neither a standalone CREATE INDEX nor a valid ALTER fragment.
            $indexSql = $this->translator->indexToCreateSql($tableName, $elementDefinition)
                ?? '/* skip unsupported index: ' . $elementName . ' */';
            return $this->statementFactory->create(
                $elementName,
                $tableName,
                self::ALTER_TYPE,
                $indexSql,
                $resource,
                $elementType
            );
        }

        $syntax = $elementType === Column::TYPE ? 'ADD COLUMN %s' : 'ADD %s';
        $statement = $this->statementFactory->create(
            $elementName,
            $tableName,
            self::ALTER_TYPE,
            sprintf($syntax, $translated),
            $resource,
            $elementType
        );
        if ($elementType === Column::TYPE) {
            $this->addOnUpdateTimestamp($statement, $tableName, $elementDefinition);
        }
        return $statement;
    }

    /**
     * @inheritdoc
     */
    public function modifyTableOption($tableName, $resource, $optionName, $optionValue)
    {
        return $this->statementFactory->create(
            $tableName,
            $tableName,
            self::ALTER_TYPE,
            '/* skip table option ' . $optionName . ' */',
            $resource
        );
    }

    /**
     * @inheritdoc
     */
    public function modifyColumn($columnName, $resource, $tableName, $columnDefinition)
    {
        $translated = $this->translator->translateFragment($columnDefinition, $tableName);
        $statement = $this->statementFactory->create(
            $columnName,
            $tableName,
            self::ALTER_TYPE,
            $this->alterColumnSql($translated),
            $resource
        );
        $this->addOnUpdateTimestamp($statement, $tableName, $columnDefinition);
        return $statement;
    }

    /**
     * MySQL replaces the whole column definition at once; Postgres changes type, NOT NULL and default separately.
     *
     * @param string $definition
     * @return string
     */
    private function alterColumnSql(string $definition): string
    {
        $pattern = '/^("[^"]+")\s+(.+?)(?:\s+(NOT NULL|NULL))?(?:\s+(DEFAULT\s.+|GENERATED\s.+))?$/is';
        if (!preg_match($pattern, trim($definition), $m)) {
            throw new \InvalidArgumentException('Cannot read column definition: ' . $definition);
        }
        $column = 'ALTER COLUMN ' . $m[1];
        $sql = [$column . ' TYPE ' . $m[2]];
        if (stripos($definition, 'GENERATED BY DEFAULT AS IDENTITY') !== false) {
            return $sql[0];
        }
        $sql[] = $column . (strtoupper($m[3] ?? '') === 'NOT NULL' ? ' SET NOT NULL' : ' DROP NOT NULL');
        $sql[] = $column . (($m[4] ?? '') === '' ? ' DROP DEFAULT' : ' SET ' . $m[4]);
        return implode(', ', $sql);
    }

    /**
     * Create the triggers of a column with ON UPDATE CURRENT_TIMESTAMP
     *
     * @param Statement $statement
     * @param string $tableName
     * @param string $definition
     * @return void
     */
    private function addOnUpdateTimestamp(Statement $statement, string $tableName, string $definition): void
    {
        if (!preg_match('/^\s*[`"]([^`"]+)[`"]\s.*\bON UPDATE CURRENT_TIMESTAMP\b/is', $definition, $m)) {
            return;
        }
        $statement->addTrigger(function () use ($statement, $tableName, $m) {
            $adapter = $this->resourceConnection->getConnection($statement->getResource());
            foreach (OnUpdateTimestamp::createStatements($tableName, $m[1]) as $sql) {
                $adapter->query($sql);
            }
        });
    }

    /**
     * @inheritdoc
     */
    public function dropElement($resource, $elementName, $tableName, $type)
    {
        $adapter = $this->resourceConnection->getConnection($resource);
        $quoted = $adapter->quoteIdentifier($elementName);
        $sql = match ($type) {
            Constraint::PRIMARY_TYPE => 'DROP CONSTRAINT IF EXISTS ' . $adapter->quoteIdentifier($tableName . '_pkey'),
            Constraint::UNIQUE_TYPE, Reference::TYPE => 'DROP CONSTRAINT IF EXISTS ' . $quoted,
            Index::TYPE => 'DROP INDEX IF EXISTS ' . $quoted,
            default => 'DROP COLUMN IF EXISTS ' . $quoted,
        };
        $statement = $this->statementFactory->create(
            $elementName,
            $tableName,
            self::ALTER_TYPE,
            $sql,
            $resource,
            $type
        );
        if ($type === Constraint::UNIQUE_TYPE) {
            // A unique key that keeps empty values first is an index without a constraint, see IndexOrder.
            $statement->addTrigger(static function () use ($adapter, $quoted) {
                $adapter->query('DROP INDEX IF EXISTS ' . $quoted);
            });
        }
        return $statement;
    }

    /**
     * @inheritdoc
     */
    public function resetAutoIncrement($tableName, $resource)
    {
        $adapter = $this->resourceConnection->getConnection($resource);
        $field = $adapter->getAutoIncrementField($tableName);
        $sql = 'SELECT 1';
        if ($field) {
            $sql = sprintf(
                "SELECT setval(pg_get_serial_sequence(%s, %s), COALESCE((SELECT MAX(%s) FROM %s), 1), true)",
                $adapter->quote($tableName),
                $adapter->quote($field),
                $adapter->quoteIdentifier($field),
                $adapter->quoteIdentifier($tableName)
            );
        }
        return $this->statementFactory->create(
            sprintf('RESET_AUTOINCREMENT_%s', $tableName),
            $tableName,
            self::ALTER_TYPE,
            $sql,
            $resource
        );
    }

    /**
     * @inheritdoc
     */
    public function compile(StatementAggregator $statementAggregator, $dryRun)
    {
        foreach ($statementAggregator->getStatementsBank() as $statementBank) {
            if ($dryRun) {
                foreach ($statementBank as $statement) {
                    $adapter = $this->resourceConnection->getConnection($statement->getResource());
                    $this->dryRunLogger->log($this->render($statement, $adapter->quoteIdentifier($statement->getTableName())));
                }
                continue;
            }
            foreach ($statementBank as $statement) {
                $this->execute($statement);
                foreach ($statement->getTriggers() as $trigger) {
                    $trigger();
                }
            }
        }
    }

    /**
     * Run a statement
     *
     * @param Statement $statement
     * @return void
     */
    private function execute(Statement $statement): void
    {
        $sql = trim($statement->getStatement());
        if ($sql === '' || str_starts_with($sql, '/*')) {
            if ($statement->getType() !== self::DROP_TYPE) {
                return;
            }
        }
        $adapter = $this->resourceConnection->getConnection($statement->getResource());
        $table = $adapter->quoteIdentifier($statement->getTableName());

        if ($statement->getType() === Index::TYPE
            || str_starts_with(strtoupper($sql), 'CREATE INDEX')
            || str_starts_with(strtoupper($sql), 'SELECT SETVAL')
            || str_starts_with(strtoupper($sql), 'SELECT 1')
        ) {
            if (!str_starts_with(strtoupper($sql), 'SELECT 1')) {
                $this->queryIdempotently($adapter, $sql);
            }
            return;
        }

        if (preg_match('/^(?:DROP|ALTER) COLUMN (?:IF EXISTS )?"([^"]+)"/', $sql, $m)) {
            foreach (OnUpdateTimestamp::dropStatements($statement->getTableName(), $m[1]) as $sql) {
                $adapter->query($sql);
            }
        }
        $this->queryIdempotently($adapter, $this->render($statement, $table));
    }

    /**
     * Declarative schema is expected to be safely re-runnable, but unlike ADD COLUMN /
     * DROP CONSTRAINT, Postgres' ALTER TABLE ADD CONSTRAINT has no IF NOT EXISTS form
     * (an already-applied constraint has to be tolerated by catching the "already
     * exists" error instead of preventing it at the SQL level).
     *
     * @param mixed $adapter
     * @param string $sql
     * @return void
     */
    private function queryIdempotently($adapter, string $sql): void
    {
        try {
            $adapter->query($sql);
        } catch (\Throwable $e) {
            if (stripos($sql, 'ADD CONSTRAINT') !== false && $this->isAlreadyExists($e)) {
                return;
            }
            throw $e;
        }
    }

    /**
     * Check whether an error says that the object already exists
     *
     * @param \Throwable $e
     * @return bool
     */
    private function isAlreadyExists(\Throwable $e): bool
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof \PDOException
                && in_array($current->errorInfo[0] ?? null, ['42710', '42P07'], true)
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Build the SQL of a statement
     *
     * @param Statement $statement
     * @param string $quotedTable
     * @return string
     */
    private function render(Statement $statement, string $quotedTable): string
    {
        $directive = $this->statementDirectives[$statement->getType()] ?? '%s %s';
        return sprintf($directive, $quotedTable, $statement->getStatement());
    }
}
