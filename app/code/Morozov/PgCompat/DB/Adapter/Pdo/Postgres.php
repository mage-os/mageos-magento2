<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line
// phpcs:disable Magento2.SQL.RawQuery -- the SQL itself is the purpose of this class

namespace Morozov\PgCompat\DB\Adapter\Pdo;

use Magento\Framework\Cache\FrontendInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\SqlDialectInterface;
use Morozov\PgCompat\DB\Adapter\PostgresAdapterInterface;
use Magento\Framework\DB\Adapter\ConnectionException;
use Magento\Framework\DB\Adapter\DeadlockException;
use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\DB\Adapter\LockWaitException;
use Magento\Framework\DB\Adapter\TableNotFoundException;
use Magento\Framework\DB\ExpressionConverter;
use Magento\Framework\DB\Ddl\Table;
use Magento\Framework\DB\Ddl\Trigger;
use Magento\Framework\DB\LoggerInterface;
use Magento\Framework\DB\Query\Generator as QueryGenerator;
use Magento\Framework\DB\Select;
use Magento\Framework\Setup\SchemaListener;
use Magento\Framework\Stdlib\StringUtils;
use Morozov\PgCompat\DB\Connection\BindCoercer;
use Morozov\PgCompat\DB\Connection\CompatBootstrap;
use Morozov\PgCompat\DB\Connection\ConnectionFactory;
use Morozov\PgCompat\DB\Connection\DdlCache;
use Morozov\PgCompat\DB\Connection\ExceptionMapper;
use Morozov\PgCompat\DB\Connection\IdentitySynchronizer;
use Morozov\PgCompat\DB\Connection\OtherUniqueKey;
use Morozov\PgCompat\DB\Connection\QueryRewriter;
use Morozov\PgCompat\DB\Connection\MixedCaseAliases;
use Morozov\PgCompat\DB\Connection\NonStrictInsert;
use Morozov\PgCompat\DB\Connection\NumberComparison;
use Morozov\PgCompat\DB\Connection\PlanCache;
use Morozov\PgCompat\DB\Connection\RejectedSyntax;
use Morozov\PgCompat\DB\Connection\RepeatedRows;
use Morozov\PgCompat\DB\Connection\StatementGuard;
use Morozov\PgCompat\DB\Dialect\ColumnDefinitionBuilder;
use Morozov\PgCompat\DB\Dialect\ListTables;
use Morozov\PgCompat\DB\Dialect\LongIdList;
use Morozov\PgCompat\DB\Dialect\NameResolver;
use Morozov\PgCompat\DB\Dialect\OnUpdateTimestamp;
use Morozov\PgCompat\DB\Dialect\PgIdentifier;
use Morozov\PgCompat\DB\Dialect\SelectWriteSql;
use Morozov\PgCompat\DB\Dialect\SqlExpressions;
use Morozov\PgCompat\DB\Dialect\TextSearchIndex;
use Morozov\PgCompat\DB\Dialect\TableSql;
use Morozov\PgCompat\DB\Dialect\TableTuning;
use Morozov\PgCompat\DB\Dialect\TypeMapper;
use Morozov\PgCompat\DB\Dialect\UpsertBuilder;
use Morozov\PgCompat\DB\Introspection\SchemaIntrospector;
use Morozov\PgCompat\DB\PostgresSelect;
use Morozov\PgCompat\DB\SelectFactory;

/**
 * Native Postgres adapter for Magento's DB layer - the sole adapter this module
 * provides (see DB\Postgres's own docblock for the resource-connection wrapper
 * that opens it).
 *
 * Extends Zend's own Postgres lineage (Zend_Db_Adapter_Pdo_Pgsql -> ...Pdo_Abstract ->
 * ...Abstract) and implements Magento's AdapterInterface directly, rather than
 * inheriting Magento\Framework\DB\Adapter\Pdo\Mysql and overriding what differs. This
 * is the shape Zend_Db's own multi-database architecture was designed around (a
 * Pdo_Mysql adapter and a Pdo_Pgsql adapter as siblings under one Abstract base), but
 * Magento's AdapterInterface - the ~94-method contract this whole framework actually
 * calls through, added on top of bare Zend_Db - has no Postgres implementation
 * anywhere in that lineage, so every one of those methods is implemented fresh here
 * instead. ~20 of them (query/insert/update/delete/fetchAll/fetchRow/quoteIdentifier/
 * quoteInto/transactions) ARE already portable via Zend_Db_Adapter_Abstract and are
 * only lightly wrapped below.
 *
 * Postgres SQL generation lives in Dialect/Connection/Introspection collaborators.
 * Public AdapterInterface methods stay here as Magento's call surface.
 */
class Postgres extends \Zend_Db_Adapter_Pdo_Pgsql implements AdapterInterface, SqlDialectInterface, PostgresAdapterInterface
{
    public const DDL_DESCRIBE = 1;
    public const DDL_CREATE = 2;
    public const DDL_INDEX = 3;
    public const DDL_FOREIGN_KEY = 4;
    private const DDL_EXISTS = 5;
    private const TRANSACTION_CONTROL =
        '/^\s*(SAVEPOINT|RELEASE\s+SAVEPOINT|ROLLBACK|COMMIT|BEGIN|START\s+TRANSACTION)/i';
    public const DDL_CACHE_PREFIX = DdlCache::PREFIX;
    public const DDL_CACHE_TAG = DdlCache::TAG;

    /**
     * @var bool
     */
    private bool $syncingIdentity = false;

    /**
     * @var int
     */
    private int $transactionLevel = 0;

    /**
     * @var bool
     */
    private bool $isRolledBack = false;

    /**
     * @var mixed
     */
    protected $_defaultStmtClass = \Morozov\PgCompat\DB\Statement\Postgres::class;

    /**
     * @var SchemaListener|null
     */
    private ?SchemaListener $schemaListener = null;

    /**
     * @var QueryGenerator|null
     */
    private ?QueryGenerator $queryGenerator = null;

    /**
     * MySQL returns the id of the first row after an insert of several rows
     *
     * @var string|null
     */
    private ?string $firstInsertedId = null;

    /**
     * @param StringUtils $string
     * @param LoggerInterface $logger
     * @param SelectFactory $selectFactory
     * @param ConnectionFactory $connectionFactory
     * @param ExceptionMapper $exceptionMapper
     * @param IdentitySynchronizer $identitySynchronizer
     * @param BindCoercer $bindCoercer
     * @param SchemaIntrospector $schemaIntrospector
     * @param ColumnDefinitionBuilder $columnBuilder
     * @param UpsertBuilder $upsertBuilder
     * @param NameResolver $names
     * @param TypeMapper $types
     * @param \Psr\Log\LoggerInterface $sqlLogger
     * @param QueryRewriter $queryRewriter
     * @param SqlExpressions $sqlExpressions
     * @param CompatBootstrap $compatBootstrap
     * @param DdlCache $ddlCache
     * @param TableSql $tableSql
     * @param TableTuning $tableTuning
     * @param ListTables $listTables
     * @param SelectWriteSql $selectWriteSql
     * @param RepeatedRows $repeatedRows
     * @param NumberComparison $numberComparison
     * @param MixedCaseAliases $mixedCaseAliases
     * @param NonStrictInsert $nonStrictInsert
     * @param RejectedSyntax $rejectedSyntax
     * @param OtherUniqueKey $otherUniqueKey
     * @param LongIdList $longIdList
     * @param StatementGuard $statementGuard
     * @param PlanCache $planCache
     * @param array $config
     */
    public function __construct(
        private readonly StringUtils $string,
        private readonly LoggerInterface $logger,
        private readonly SelectFactory $selectFactory,
        private readonly ConnectionFactory $connectionFactory,
        private readonly ExceptionMapper $exceptionMapper,
        private readonly IdentitySynchronizer $identitySynchronizer,
        private readonly BindCoercer $bindCoercer,
        private readonly SchemaIntrospector $schemaIntrospector,
        private readonly ColumnDefinitionBuilder $columnBuilder,
        private readonly UpsertBuilder $upsertBuilder,
        private readonly NameResolver $names,
        private readonly TypeMapper $types,
        private readonly \Psr\Log\LoggerInterface $sqlLogger,
        private readonly QueryRewriter $queryRewriter,
        private readonly SqlExpressions $sqlExpressions,
        private readonly CompatBootstrap $compatBootstrap,
        private readonly DdlCache $ddlCache,
        private readonly TableSql $tableSql,
        private readonly TableTuning $tableTuning,
        private readonly ListTables $listTables,
        private readonly SelectWriteSql $selectWriteSql,
        private readonly RepeatedRows $repeatedRows,
        private readonly NumberComparison $numberComparison,
        private readonly MixedCaseAliases $mixedCaseAliases,
        private readonly NonStrictInsert $nonStrictInsert,
        private readonly RejectedSyntax $rejectedSyntax,
        private readonly OtherUniqueKey $otherUniqueKey,
        private readonly LongIdList $longIdList,
        private readonly StatementGuard $statementGuard,
        private readonly PlanCache $planCache,
        array $config = []
    ) {
        try {
            parent::__construct($config);
        } catch (\Zend_Db_Adapter_Exception $e) {
            throw new \InvalidArgumentException($e->getMessage(), (int) $e->getCode(), $e);
        }
    }

    // -----------------------------------------------------------------
    // Connection / quoting
    // -----------------------------------------------------------------

    /**
     * @inheritdoc
     */
    protected function _connect()
    {
        if ($this->_connection) {
            return;
        }
        // The configuration itself stays as it was given, so that a closed connection can be opened again.
        $config = $this->connectionFactory->normalize($this->_config);
        $this->logger->startTimer();
        $this->_connection = $this->connectionFactory->connect($config, $this->planCache);
        $this->logger->logStats(LoggerInterface::TYPE_CONNECT, '');
        $this->compatBootstrap->markDirty();
        $this->compatBootstrap->ensure($this->_connection, fn (string $table) => $this->resetDdlCache($table));
    }

    /**
     * @inheritdoc
     */
    protected function _dsn()
    {
        return $this->connectionFactory->dsn($this->connectionFactory->normalize($this->_config));
    }

    /**
     * Int/float scalars are always quoted as string literals (e.g. '5', not 5).
     * Unlike MySQL, Postgres has no implicit string<->numeric coercion in binary
     * operators; quoting a scalar as an "unknown"-typed literal lets Postgres infer
     * its actual type from context (the compared column) instead, matching the
     * leniency core's generated SQL assumes.
     *
     * @param mixed $value
     */
    protected function _quote($value)
    {
        if (is_int($value) || is_float($value)) {
            return PgIdentifier::quoteValue((string) $value);
        }
        return parent::_quote($value);
    }

    /**
     * @inheritdoc
     */
    public function quoteInto($text, $value, $type = null, $count = null)
    {
        if (is_array($value) && empty($value)) {
            $value = new \Zend_Db_Expr('NULL');
        } else {
            $value = $this->sqlExpressions->coerceQuoteIntoValue((string) $text, $value);
        }
        if ($type === \Zend_Db::INT_TYPE && is_array($value)) {
            $condition = $this->longIdList->condition((string) $text, $value);
            if ($condition !== null) {
                return $condition;
            }
        }
        if ($value instanceof \DateTimeInterface) {
            $value = $value->format('Y-m-d H:i:s');
        }
        return parent::quoteInto($text, $value, $type, $count);
    }

    /**
     * @inheritdoc
     */
    public function select()
    {
        return $this->selectFactory->create($this);
    }

    // -----------------------------------------------------------------
    // Query pipeline: savepoints, exception mapping, identity sync - collapsed into
    // one override since Zend_Db_Adapter_Abstract doesn't split query() into
    // _prepareQuery()/_query() hooks the way Magento's own Mysql adapter does.
    //
    // Deliberately does not run any general-purpose SQL-text rewrite: core's
    // MySQL-shaped SQL is fixed at the source. QueryRewriter holds the two
    // remaining exceptions (SHOW TABLES/TRIGGERS, ON DUPLICATE KEY).
    // -----------------------------------------------------------------

    /**
     * @inheritdoc
     */
    public function query($sql, $bind = [])
    {
        $this->_connect();
        if ($sql instanceof Select && empty($bind)) {
            $bind = $sql->getBind();
        }
        $sqlString = $sql instanceof PostgresSelect ? $sql->assembleForResult() : (string) $sql;
        if (!$this->compatBootstrap->isReady()
            && !preg_match('/^\s*(DROP|CREATE)\s+(SCHEMA|DATABASE)\b/i', $sqlString)
        ) {
            $this->compatBootstrap->ensure($this->_connection, fn (string $table) => $this->resetDdlCache($table));
            $this->statementGuard->forget();
        }
        $sqlString = $this->queryRewriter->rewrite($sqlString, $this);
        $isInsert = (bool) preg_match('/^\s*INSERT\b/i', $sqlString);
        $returnsId = false;
        if ($isInsert) {
            $this->firstInsertedId = null;
            $idColumn = $this->syncingIdentity ? null : $this->identitySynchronizer->generatedColumn($this, $sqlString);
            if ($idColumn !== null) {
                // SQL written by hand may end with a semicolon, which would end the statement before RETURNING.
                $sqlString = rtrim($sqlString, "; \t\n\r") . NonStrictInsert::RETURNING
                    . $this->quoteIdentifier($idColumn);
                $returnsId = true;
            }
        }

        $isGuarded = !$this->syncingIdentity && $this->transactionLevel > 0;
        if ($isGuarded && preg_match(self::TRANSACTION_CONTROL, $sqlString)) {
            $this->statementGuard->forget();
            $isGuarded = false;
        }
        if ($isGuarded) {
            $this->statementGuard->before($this->_connection);
        }
        $result = null;
        try {
            $this->logger->startTimer();
            $result = $this->queryWithPlan($sqlString, $bind, $isGuarded) ?? parent::query($sqlString, $bind);
            if ($isGuarded) {
                $this->statementGuard->succeeded($sqlString);
            }
            if ($returnsId) {
                $id = $result->fetchColumn();
                $this->firstInsertedId = $id === false ? null : (string) $id;
            }
            $this->syncIdentityAfterSql($sqlString);
            $this->copyIndexesAfterTableLike($sqlString);
            if (stripos($sqlString, 'DROP SCHEMA') !== false) {
                $this->compatBootstrap->markDirty();
                $this->resetDdlCache();
            }
            return $result;
        } catch (\Exception $e) {
            if ($isGuarded) {
                try {
                    $this->statementGuard->failed($this->_connection);
                    // phpcs:ignore Magento2.CodeAnalysis.EmptyBlock -- the first error is the one to report
                } catch (\Exception $ignored) {
                }
            }
            $repaired = $this->repair($sqlString, $bind, $e->getMessage());
            if ($repaired !== null) {
                return $this->query(...$repaired);
            }
            $mapped = $this->exceptionMapper->map($e);
            $this->logQueryFailure($sqlString, $mapped);
            throw $mapped;
        } finally {
            $this->logger->logStats(LoggerInterface::TYPE_QUERY, $sqlString, $bind, $result);
        }
    }

    /**
     * Runs a SELECT with the plan of an earlier one that had other values.
     *
     * @param string $sql
     * @param mixed $bind
     * @param bool $isGuarded
     * @return \Zend_Db_Statement_Interface|null Null when the statement has to run as it is
     */
    private function queryWithPlan(string $sql, $bind, bool $isGuarded): ?\Zend_Db_Statement_Interface
    {
        // In a transaction that is not guarded an error could not be undone.
        if (!$isGuarded && $this->_connection->inTransaction()) {
            return null;
        }
        $execute = $this->planCache->find($sql, $bind, $this->_connection);
        if ($execute === null) {
            return null;
        }
        try {
            $result = parent::query($execute);
            $this->planCache->succeeded();
            return $result;
        } catch (\Exception $e) {
            if (!$this->planCache->failed($e->getMessage())) {
                throw $e;
            }
        }
        if ($isGuarded) {
            $this->statementGuard->failed($this->_connection);
        }
        $result = parent::query($sql, $bind);
        $this->planCache->worksOnlyAsWritten($this->_connection);
        return $result;
    }

    /**
     * Rewrites a statement that MySQL accepts and Postgres has just rejected.
     *
     * @param string $sql
     * @param mixed $bind
     * @param string $error
     * @return array{0: string, 1: mixed}|null The statement and its bind, or null when the error is a real one
     */
    private function repair(string $sql, $bind, string $error): ?array
    {
        $state = preg_match('/SQLSTATE\[(\w+)\]/', $error, $m) ? $m[1] : '';
        if ($state === RepeatedRows::SQLSTATE) {
            $rewritten = $this->repeatedRows->keepLast($sql, $this->_connection);
            return $rewritten === null ? null : [$rewritten, $bind];
        }
        if ($state === OtherUniqueKey::SQLSTATE) {
            $rewritten = $this->otherUniqueKey->nameViolatedKey($sql, $error, $this->_connection);
            return $rewritten === null ? null : [$rewritten, $bind];
        }
        if (in_array($state, NumberComparison::SQLSTATES, true)
            && preg_match('/^[\s(]*SELECT\b/i', $sql)
        ) {
            return $this->numberComparison->withNumber($sql, is_array($bind) ? $bind : [$bind], $error);
        }
        $hasText = (bool) preg_match(NonStrictInsert::TEXT_AS_NUMBER, $error);
        if ($hasText || in_array($state, NonStrictInsert::SQLSTATES, true)) {
            $rewritten = $this->nonStrictInsert->adjustValues($sql, $this->_connection, $hasText);
            return $rewritten === null ? null : [$rewritten, $bind];
        }
        if (in_array($state, MixedCaseAliases::SQLSTATES, true)) {
            $rewritten = $this->mixedCaseAliases->quoteReferences($sql);
            if ($rewritten !== null) {
                return [$rewritten, $bind];
            }
        }
        if (in_array($state, RejectedSyntax::SQLSTATES, true)) {
            $rewritten = $this->rejectedSyntax->repair($sql, $error);
            return $rewritten === null ? null : [$rewritten, $bind];
        }
        return null;
    }

    /**
     * Deprecated alias for query() on Magento's Mysql adapter. Core still calls it
     * (e.g. CatalogRule IndexerTableSwapper restoring triggers after a rename).
     *
     * @param mixed $sql
     * @param mixed $bind
     * @return mixed
     */
    public function multiQuery($sql, $bind = [])
    {
        return $this->query($sql, $bind);
    }

    /**
     * Log a rejected query, except for failures that core expects
     *
     * @param string $sql
     * @param \Exception $mapped
     * @return void
     */
    private function logQueryFailure(string $sql, \Exception $mapped): void
    {
        $expected = $mapped instanceof DeadlockException
            || $mapped instanceof LockWaitException
            || $mapped instanceof DuplicateException
            || $mapped instanceof TableNotFoundException
            || $mapped instanceof ConnectionException;
        $context = ['sql' => $sql, 'exception' => $mapped->getMessage()];
        if ($expected) {
            $this->sqlLogger->debug('Postgres query failed (expected/retryable)', $context);
        } else {
            $this->sqlLogger->error('Postgres query failed', $context);
        }
    }

    /**
     * Move the sequence after an insert with an explicit id
     *
     * @param string $sql
     * @return void
     */
    private function syncIdentityAfterSql(string $sql): void
    {
        if ($this->syncingIdentity) {
            return;
        }
        $this->syncingIdentity = true;
        try {
            $this->identitySynchronizer->syncAfterInsert($this->_connection, $this, $sql);
        } finally {
            $this->syncingIdentity = false;
        }
    }

    /**
     * @inheritdoc
     */
    public function lastInsertId($tableName = null, $primaryKey = null)
    {
        $this->_connect();
        if ($this->firstInsertedId !== null) {
            return $this->firstInsertedId;
        }
        return $this->identitySynchronizer->resolveLastInsertId($this->_connection, $this, $tableName, $primaryKey);
    }

    /**
     * Copy the indexes after CREATE TABLE LIKE
     *
     * @param string $sql
     * @return void
     */
    private function copyIndexesAfterTableLike(string $sql): void
    {
        if (stripos($sql, 'TEMPORARY') !== false) {
            return;
        }
        if (!preg_match(
            '/^\s*CREATE\s+TABLE\s+"?([A-Za-z0-9_]+)"?\s+\(LIKE\s+"?([A-Za-z0-9_]+)"?/i',
            $sql,
            $m
        )) {
            return;
        }
        $this->copyTableIndexesAndConstraints($m[2], $m[1]);
    }

    /**
     * Copy the indexes and constraints of one table to another
     *
     * @param string $from
     * @param string $to
     * @return void
     */
    private function copyTableIndexesAndConstraints(string $from, string $to): void
    {
        $toIdent = $this->quoteIdentifier($to);
        $this->resetDdlCache($from);
        foreach ($this->getIndexList($from) as $index) {
            $type = $index['INDEX_TYPE'] ?? '';
            $cols = $index['COLUMNS_LIST'] ?? [];
            if (!$cols) {
                continue;
            }
            $quotedCols = implode(',', array_map([$this, 'quoteIdentifier'], $cols));
            if ($type === 'primary') {
                $this->_connection->exec(sprintf('ALTER TABLE %s ADD PRIMARY KEY (%s)', $toIdent, $quotedCols));
                continue;
            }
            $name = $this->quoteIdentifier($this->names->relationName($index['KEY_NAME'], $to));
            if ($type === 'unique') {
                $this->_connection->exec(sprintf(
                    'ALTER TABLE %s ADD CONSTRAINT %s UNIQUE (%s)',
                    $toIdent,
                    $name,
                    $quotedCols
                ));
                continue;
            }
            $this->_connection->exec(sprintf('CREATE INDEX %s ON %s (%s)', $name, $toIdent, $quotedCols));
        }
        foreach ($this->fetchCol(OnUpdateTimestamp::columnsQuery($from)) as $column) {
            foreach (OnUpdateTimestamp::createStatements($to, $column) as $sql) {
                $this->_connection->exec($sql);
            }
        }
        $this->tableTuning->apply($this->_connection, $to);
        $this->resetDdlCache($to);
    }

    // -----------------------------------------------------------------
    // Transactions - nesting counter is generic Magento behavior layered on top of a
    // single real DB transaction (Zend_Db_Adapter_Abstract's own begin/commit/rollback),
    // no MySQL-specific SQL involved; ported directly. Per-statement SAVEPOINTs in
    // query() above are a separate, unrelated mechanism (surviving one bad statement
    // inside an open transaction).
    // -----------------------------------------------------------------

    /**
     * @inheritdoc
     */
    public function beginTransaction()
    {
        if ($this->isRolledBack) {
            throw new \Exception(AdapterInterface::ERROR_ROLLBACK_INCOMPLETE_MESSAGE);
        }
        if ($this->transactionLevel === 0) {
            $this->logger->startTimer();
            try {
                $this->_connect();
                parent::beginTransaction();
                $this->statementGuard->begin();
            } finally {
                $this->logger->logStats(LoggerInterface::TYPE_TRANSACTION, 'BEGIN');
            }
        }
        ++$this->transactionLevel;
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function commit()
    {
        if ($this->transactionLevel === 1 && !$this->isRolledBack) {
            $this->logger->startTimer();
            parent::commit();
            $this->logger->logStats(LoggerInterface::TYPE_TRANSACTION, 'COMMIT');
        } elseif ($this->transactionLevel === 0) {
            throw new \Exception(AdapterInterface::ERROR_ASYMMETRIC_COMMIT_MESSAGE);
        } elseif ($this->isRolledBack) {
            throw new \Exception(AdapterInterface::ERROR_ROLLBACK_INCOMPLETE_MESSAGE);
        }
        --$this->transactionLevel;
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function rollBack()
    {
        if ($this->transactionLevel === 1) {
            $this->logger->startTimer();
            parent::rollBack();
            $this->isRolledBack = false;
            $this->logger->logStats(LoggerInterface::TYPE_TRANSACTION, 'ROLLBACK');
        } elseif ($this->transactionLevel === 0) {
            throw new \Exception(AdapterInterface::ERROR_ASYMMETRIC_ROLLBACK_MESSAGE);
        } else {
            $this->isRolledBack = true;
        }
        --$this->transactionLevel;
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function getTransactionLevel()
    {
        return $this->transactionLevel;
    }

    // -----------------------------------------------------------------
    // Schema introspection - delegates to SchemaIntrospector, wrapped in the DDL
    // cache contract AdapterInterface expects.
    // -----------------------------------------------------------------

    /**
     * @inheritdoc
     */
    public function isTableExists($tableName, $schemaName = null)
    {
        return $this->schemaIntrospector->tableExists($this, $tableName, $schemaName ?: 'public');
    }

    /**
     * @inheritdoc
     */
    public function describeTable($tableName, $schemaName = null)
    {
        $schemaName = $schemaName ?: 'public';
        $cacheKey = $this->_getTableName($tableName, $schemaName);
        $ddl = $this->loadDdlCache($cacheKey, self::DDL_DESCRIBE);
        if ($ddl !== false) {
            return $ddl;
        }
        $ddl = $this->schemaIntrospector->describeColumns($this, $tableName, $schemaName);
        $this->saveDdlCache($cacheKey, self::DDL_DESCRIBE, $ddl);
        return $ddl;
    }

    /**
     * Whether the admin shows the table as a list sorted by any of its columns, see {@see ListTables}.
     *
     * @param string $tableName
     * @return bool
     */
    public function isListTable(string $tableName): bool
    {
        return $this->listTables->contains($tableName);
    }

    /**
     * @inheritdoc
     */
    public function getIndexList($tableName, $schemaName = null)
    {
        $schemaName = $schemaName ?: 'public';
        $cacheKey = $this->_getTableName($tableName, $schemaName);
        $ddl = $this->loadDdlCache($cacheKey, self::DDL_INDEX);
        if ($ddl !== false) {
            return $ddl;
        }
        $ddl = $this->schemaIntrospector->indexList($this, $tableName, $schemaName);
        $this->saveDdlCache($cacheKey, self::DDL_INDEX, $ddl);
        return $ddl;
    }

    /**
     * @inheritdoc
     */
    public function getForeignKeys($tableName, $schemaName = null)
    {
        $schemaName = $schemaName ?: 'public';
        $cacheKey = $this->_getTableName($tableName, $schemaName);
        $ddl = $this->loadDdlCache($cacheKey, self::DDL_FOREIGN_KEY);
        if ($ddl !== false) {
            return $ddl;
        }
        $ddl = $this->schemaIntrospector->foreignKeys($this, $tableName, $schemaName);
        $this->saveDdlCache($cacheKey, self::DDL_FOREIGN_KEY, $ddl);
        return $ddl;
    }

    /**
     * @inheritdoc
     */
    public function tableColumnExists($tableName, $columnName, $schemaName = null)
    {
        foreach ($this->describeTable($tableName, $schemaName) as $column) {
            if ($column['COLUMN_NAME'] == $columnName) {
                return true;
            }
        }
        return false;
    }

    /**
     * @inheritdoc
     */
    public function getTables($likeCondition = null)
    {
        $sql = "SELECT tablename FROM pg_tables WHERE schemaname = 'public'";
        if ($likeCondition !== null) {
            $sql .= ' AND tablename LIKE ' . $this->quote($likeCondition);
        }
        return $this->fetchCol($sql);
    }

    /**
     * @inheritdoc
     */
    public function showTableStatus($tableName, $schemaName = null)
    {
        $name = $this->_getTableName($tableName, $schemaName);
        $autoIncrement = 1;
        try {
            $identity = $this->getAutoIncrementField($name);
            if ($identity) {
                $seq = $this->fetchOne(
                    'SELECT pg_get_serial_sequence(' . $this->quote($name) . ', ' . $this->quote($identity) . ')'
                );
                if ($seq) {
                    $row = $this->fetchRow('SELECT last_value, is_called FROM ' . $seq);
                    $autoIncrement = !empty($row['is_called'])
                        ? (int) $row['last_value'] + 1
                        : (int) $row['last_value'];
                }
            }
            // phpcs:ignore Magento2.CodeAnalysis.EmptyBlock -- without a sequence there is no next number
        } catch (\Exception $e) {
        }
        return [
            'Name' => $name,
            'Engine' => 'innodb',
            'Rows' => 0,
            'Auto_increment' => (string) $autoIncrement,
            'Collation' => 'utf8mb4_general_ci',
            'Comment' => '',
        ];
    }

    /**
     * @inheritdoc
     */
    public function getPrimaryKeyName($tableName, $schemaName = null)
    {
        $indexes = $this->getIndexList($tableName, $schemaName);
        foreach ($indexes as $index) {
            if (($index['INDEX_TYPE'] ?? null) === AdapterInterface::INDEX_TYPE_PRIMARY) {
                return $index['KEY_NAME'];
            }
        }
        return 'PK_' . strtoupper((string) $tableName);
    }

    /**
     * @inheritdoc
     */
    public function getAutoIncrementField($tableName, $schemaName = null)
    {
        $indexName = $this->getPrimaryKeyName($tableName, $schemaName);
        $indexes = $this->getIndexList($tableName, $schemaName);
        if ($indexName && isset($indexes[$indexName]) && count($indexes[$indexName]['COLUMNS_LIST']) === 1) {
            return current($indexes[$indexName]['COLUMNS_LIST']);
        }
        return false;
    }

    /**
     * Get a checksum of the rows of each table
     *
     * MySQL's CHECKSUM TABLE has no Postgres equivalent - hashes the concatenated row
     * data instead, which serves the same "did this table's content change" purpose.
     *
     * @param mixed $tableNames
     * @param mixed $schemaName
     */
    public function getTablesChecksum($tableNames, $schemaName = null)
    {
        $result = [];
        $tableNames = is_array($tableNames) ? $tableNames : [$tableNames];
        foreach ($tableNames as $tableName) {
            $table = $this->quoteIdentifier($this->_getTableName($tableName, $schemaName));
            $result[$tableName] = $this->fetchOne(
                sprintf('SELECT md5(CAST((array_agg(t.*)) AS text)) FROM %s AS t', $table)
            );
        }
        return $result;
    }

    /**
     * @inheritdoc
     */
    public function decodeVarbinary($value)
    {
        return $value;
    }

    // -----------------------------------------------------------------
    // DDL cache - generic (serializer + optional cache frontend), no MySQL-specific
    // logic; ported from Magento\Framework\DB\Adapter\Pdo\Mysql almost verbatim.
    // -----------------------------------------------------------------

    /**
     * Get the table name with its schema
     *
     * @param mixed $tableName
     * @param mixed $schemaName
     * @return mixed
     */
    protected function _getTableName($tableName, $schemaName = null)
    {
        return ($schemaName ? $schemaName . '.' : '') . $tableName;
    }

    /**
     * @inheritdoc
     */
    public function loadDdlCache($tableCacheKey, $ddlType)
    {
        return $this->ddlCache->load((string) $tableCacheKey, (int) $ddlType);
    }

    /**
     * @inheritdoc
     */
    public function saveDdlCache($tableCacheKey, $ddlType, $data)
    {
        $this->ddlCache->save((string) $tableCacheKey, (int) $ddlType, $data);
        return $this;
    }

    /**
     * Live-verified bug: describeTable()/getIndexList()/getForeignKeys() all normalize
     * a null $schemaName to 'public' before computing their cache key, but callers of
     * resetDdlCache() pass $schemaName through as-is (almost always null). Without the
     * same normalization, the key this method cleared never matched "public.tablename".
     *
     * @param mixed $tableName
     * @param mixed $schemaName
     */
    public function resetDdlCache($tableName = null, $schemaName = null)
    {
        $this->ddlCache->reset(
            $tableName,
            $schemaName,
            [self::DDL_DESCRIBE, self::DDL_CREATE, self::DDL_INDEX, self::DDL_FOREIGN_KEY, self::DDL_EXISTS]
        );
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function allowDdlCache()
    {
        $this->ddlCache->allow();
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function disallowDdlCache()
    {
        $this->ddlCache->disallow();
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function setCacheAdapter(FrontendInterface $cacheAdapter)
    {
        $this->ddlCache->setCacheAdapter($cacheAdapter);
        return $this;
    }

    /**
     * Get the schema listener
     *
     * @return SchemaListener
     */
    public function getSchemaListener(): SchemaListener
    {
        if ($this->schemaListener === null) {
            $this->schemaListener = \Magento\Framework\App\ObjectManager::getInstance()->create(SchemaListener::class);
        }
        return $this->schemaListener;
    }

    /**
     * Get the generator of batch queries
     *
     * @return QueryGenerator
     */
    private function getQueryGenerator(): QueryGenerator
    {
        if ($this->queryGenerator === null) {
            $this->queryGenerator = \Magento\Framework\App\ObjectManager::getInstance()->create(QueryGenerator::class);
        }
        return $this->queryGenerator;
    }

    // -----------------------------------------------------------------
    // DDL: tables - native Postgres generation from Table/Column DTOs via
    // ColumnDefinitionBuilder/IndexDefinitionBuilder.
    // -----------------------------------------------------------------

    /**
     * @inheritdoc
     */
    public function newTable($tableName = null, $schemaName = null)
    {
        $table = new Table();
        if ($tableName !== null) {
            $table->setName($tableName);
        }
        if ($schemaName !== null) {
            $table->setSchema($schemaName);
        }
        return $table;
    }

    /**
     * @inheritdoc
     */
    public function createTable(Table $table)
    {
        $this->getSchemaListener()->createTable($table);
        $built = $this->tableSql->createTable($table);
        $result = $this->query($built['sql']);
        foreach ($built['deferred'] as $indexSql) {
            $this->query($indexSql);
        }
        foreach ($table->getColumns() as $column) {
            $this->addOnUpdateTimestamp($table->getName(), $column['COLUMN_NAME'], $column);
        }
        $this->tableTuning->apply($this->_connection, $this->bareTableName($table->getName()));
        $this->resetDdlCache($table->getName(), $table->getSchema());
        return $result;
    }

    /**
     * @inheritdoc
     */
    public function createTemporaryTable(Table $table)
    {
        return $this->query($this->tableSql->createTemporaryTable($table));
    }

    /**
     * @inheritdoc
     */
    public function createTemporaryTableLike($temporaryTableName, $originTableName, $ifNotExists = false)
    {
        $sql = sprintf(
            'CREATE TEMPORARY TABLE%s %s (LIKE %s INCLUDING ALL)',
            $ifNotExists ? ' IF NOT EXISTS' : '',
            $this->quoteIdentifier($this->_getTableName($temporaryTableName)),
            $this->quoteIdentifier($this->_getTableName($originTableName))
        );
        return $this->query($sql);
    }

    /**
     * Create a table with the structure of another one
     *
     * Non-temporary counterpart to createTemporaryTableLike() for Magento indexers
     * that still emit MySQL `CREATE TABLE x LIKE y` (CatalogRule IndexerTableSwapper).
     *
     * @param mixed $newTableName
     * @param mixed $originTableName
     */
    public function createTableLike($newTableName, $originTableName)
    {
        // Deliberately not INCLUDING ALL: INCLUDING ALL pulls in INDEXES too, which
        // copies the origin table's PRIMARY KEY/UNIQUE constraints onto the new table by
        // itself - copyIndexesAfterTableLike()/copyTableIndexesAndConstraints() below
        // (triggered by query() for this exact "CREATE TABLE ... (LIKE ...)" shape) then
        // tries to add the same PRIMARY KEY a second time and Postgres rejects it
        // ("multiple primary keys ... are not allowed"). Everything else INCLUDING ALL
        // would copy (defaults, generated/identity columns, comments, storage) is safe
        // to keep since nothing else re-derives it.
        return $this->query(sprintf(
            'CREATE TABLE %s (LIKE %s INCLUDING DEFAULTS INCLUDING GENERATED INCLUDING IDENTITY'
                . ' INCLUDING COMMENTS INCLUDING STORAGE)',
            $this->quoteIdentifier($newTableName),
            $this->quoteIdentifier($originTableName)
        ));
    }

    /**
     * @inheritdoc
     */
    public function dropTemporaryTable($tableName, $schemaName = null)
    {
        // Core also calls this with names of permanent tables; pg_temp makes sure that only a temporary one goes.
        $this->query('DROP TABLE IF EXISTS pg_temp.' . $this->quoteIdentifier($this->bareTableName($tableName)));
        return true;
    }

    /**
     * @inheritdoc
     */
    public function dropTable($tableName, $schemaName = null)
    {
        $table = $this->quoteIdentifier($this->_getTableName($tableName, $schemaName));
        $this->query('DROP TABLE IF EXISTS ' . $table . ' CASCADE');
        $this->resetDdlCache($tableName, $schemaName);
        $this->getSchemaListener()->dropTable($tableName);
        return true;
    }

    /**
     * @inheritdoc
     */
    public function truncateTable($tableName, $schemaName = null)
    {
        $table = $this->quoteIdentifier($this->_getTableName($tableName, $schemaName));
        // Without CASCADE: as in MySQL, a table that others refer to is not emptied together with them.
        $this->query('TRUNCATE TABLE ' . $table . ' RESTART IDENTITY');
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function renameTable($oldTableName, $newTableName, $schemaName = null)
    {
        return $this->renameTablesBatch([['oldName' => $oldTableName, 'newName' => $newTableName]]);
    }

    /**
     * @inheritdoc
     */
    public function renameTablesBatch(array $tablePairs)
    {
        if (count($tablePairs) === 0) {
            throw new \Zend_Db_Exception('Please provide tables for rename');
        }
        foreach ($tablePairs as $pair) {
            $this->query(sprintf(
                'ALTER TABLE %s RENAME TO %s',
                $this->quoteIdentifier($pair['oldName']),
                $this->quoteIdentifier($pair['newName'])
            ));
            $this->resetDdlCache($pair['oldName']);
            $this->resetDdlCache($pair['newName']);
        }
        return true;
    }

    /**
     * Mysql adapter's SHOW CREATE TABLE wrapper. Core (Mview changelog, Installer)
     * only inspects the text for a utf8mb4 charset marker; Postgres has no per-table
     * charset, so an empty string makes those checks no-ops.
     *
     * @param mixed $tableName
     * @param mixed $schemaName
     * @return mixed
     */
    public function getCreateTable($tableName, $schemaName = null)
    {
        return '';
    }

    /**
     * @inheritdoc
     */
    public function createTableByDdl($tableName, $newTableName)
    {
        $describe = $this->describeTable($tableName);
        $table = $this->newTable($newTableName)->setComment($this->string->upperCaseWords($newTableName, '_', ' '));
        foreach ($describe as $columnData) {
            // describeTable() already ran DATA_TYPE through TypeMapper::toMagentoType() -
            // it's the raw MySQL-DESCRIBE-style name ('int', 'varchar', ...), not a
            // Postgres catalog type, so re-running toMagentoType() on it here would be a
            // redundant (if coincidentally harmless) second translation. What it does
            // need is ddlTypeForRawType(), since Table::addColumn() requires an actual
            // Table::TYPE_* constant and several of those raw names aren't one (see that
            // method's own docblock).
            $magentoType = $this->types->ddlTypeForRawType($columnData['DATA_TYPE']);
            $table->addColumn(
                $columnData['COLUMN_NAME'],
                $magentoType,
                $columnData['LENGTH'],
                [
                    'nullable' => $columnData['NULLABLE'],
                    'default' => $columnData['DEFAULT'] === 'CURRENT_TIMESTAMP'
                        ? Table::TIMESTAMP_INIT
                        : $columnData['DEFAULT'],
                    'precision' => $columnData['PRECISION'],
                    'scale' => $columnData['SCALE'],
                    'identity' => $columnData['IDENTITY'],
                    'primary' => $columnData['PRIMARY'],
                    'primary_position' => $columnData['PRIMARY_POSITION'],
                ],
                $columnData['COLUMN_NAME']
            );
        }
        foreach ($this->getIndexList($tableName) as $indexData) {
            if ($indexData['INDEX_TYPE'] === AdapterInterface::INDEX_TYPE_PRIMARY) {
                continue;
            }
            $table->addIndex($indexData['KEY_NAME'], $indexData['COLUMNS_LIST'], ['type' => $indexData['INDEX_TYPE']]);
        }
        return $table;
    }

    // -----------------------------------------------------------------
    // DDL: columns
    // -----------------------------------------------------------------

    /**
     * @inheritdoc
     */
    public function addColumn($tableName, $columnName, $definition, $schemaName = null)
    {
        $this->getSchemaListener()->addColumn($tableName, $columnName, $definition);
        if ($this->tableColumnExists($tableName, $columnName, $schemaName)) {
            return true;
        }
        $primaryKeySql = '';
        $options = is_array($definition) ? $definition : [];
        if (is_array($definition)) {
            $definition = array_change_key_case($definition, CASE_UPPER);
            if (empty($definition['COMMENT'])) {
                throw new \Zend_Db_Exception('Impossible to create a column without comment.');
            }
            if (!empty($definition['PRIMARY'])) {
                $primaryKeySql = sprintf(', ADD PRIMARY KEY (%s)', $this->quoteIdentifier($columnName));
            }
            $definition = $this->tableSql->columnDefinition($definition);
        }
        $result = $this->query(sprintf(
            'ALTER TABLE %s ADD COLUMN %s %s%s',
            $this->quoteIdentifier($this->_getTableName($tableName, $schemaName)),
            $this->quoteIdentifier($columnName),
            $definition,
            $primaryKeySql
        ));
        $this->addOnUpdateTimestamp($this->_getTableName($tableName, $schemaName), $columnName, $options);
        $this->resetDdlCache($tableName, $schemaName);
        return $result;
    }

    /**
     * @inheritdoc
     */
    public function dropColumn($tableName, $columnName, $schemaName = null)
    {
        if (!$this->tableColumnExists($tableName, $columnName, $schemaName)) {
            return true;
        }
        $this->getSchemaListener()->dropColumn($tableName, $columnName);
        $alterDrop = [];
        $indexes = $this->getIndexList($tableName, $schemaName);
        foreach ($this->getForeignKeys($tableName, $schemaName) as $fkProp) {
            if ($fkProp['COLUMN_NAME'] == $columnName) {
                $this->getSchemaListener()->dropForeignKey($tableName, $fkProp['FK_NAME']);
                $alterDrop[] = 'DROP CONSTRAINT ' . $this->quoteIdentifier($fkProp['FK_NAME']);
            }
        }
        foreach ($indexes as $idxData) {
            $idxColumns = $idxData['COLUMNS_LIST'];
            $idxColumnKey = array_search($columnName, $idxColumns);
            if ($idxColumnKey !== false && count($idxColumns) === 1) {
                $this->getSchemaListener()->dropIndex($tableName, $idxData['KEY_NAME'], 'index');
            }
        }
        $this->dropOnUpdateTimestamp($this->_getTableName($tableName, $schemaName), $columnName);
        $alterDrop[] = 'DROP COLUMN ' . $this->quoteIdentifier($columnName);
        $result = $this->query(sprintf(
            'ALTER TABLE %s %s',
            $this->quoteIdentifier($this->_getTableName($tableName, $schemaName)),
            implode(', ', $alterDrop)
        ));
        $this->resetDdlCache($tableName, $schemaName);
        $this->restoreIndexesWithoutColumn($tableName, $columnName, $indexes, $schemaName);
        return $result;
    }

    /**
     * MySQL only takes the dropped column out of an index over several columns; Postgres drops the whole index.
     *
     * @param string $tableName
     * @param string $columnName
     * @param array $indexes
     * @param string|null $schemaName
     * @return void
     */
    private function restoreIndexesWithoutColumn(
        string $tableName,
        string $columnName,
        array $indexes,
        ?string $schemaName
    ): void {
        $present = array_column($this->getIndexList($tableName, $schemaName), 'COLUMNS_LIST');
        foreach ($indexes as $index) {
            $left = array_values(array_diff($index['COLUMNS_LIST'], [$columnName]));
            if (!$left
                || count($left) === count($index['COLUMNS_LIST'])
                || $index['INDEX_TYPE'] === AdapterInterface::INDEX_TYPE_PRIMARY
                || in_array($left, $present, true)
            ) {
                continue;
            }
            $this->query(sprintf(
                'CREATE %sINDEX %s ON %s (%s)',
                $index['INDEX_TYPE'] === AdapterInterface::INDEX_TYPE_UNIQUE ? 'UNIQUE ' : '',
                $this->quoteIdentifier($index['RELATION_NAME']),
                $this->quoteIdentifier($this->_getTableName($tableName, $schemaName)),
                implode(',', array_map([$this, 'quoteIdentifier'], $left))
            ));
            $present[] = $left;
        }
        $this->resetDdlCache($tableName, $schemaName);
    }

    /**
     * Postgres has no combined MySQL-style CHANGE COLUMN statement - renaming,
     * retyping, and changing nullability/default each need their own ALTER COLUMN
     * (or ALTER TABLE ... RENAME COLUMN) clause, so this issues several separate
     * statements instead of one.
     *
     * @param mixed $tableName
     * @param mixed $oldColumnName
     * @param mixed $newColumnName
     * @param mixed $definition
     * @param mixed $flushData
     * @param mixed $schemaName
     */
    public function changeColumn(
        $tableName,
        $oldColumnName,
        $newColumnName,
        $definition,
        $flushData = false,
        $schemaName = null
    ) {
        $this->getSchemaListener()->changeColumn($tableName, $oldColumnName, $newColumnName, $definition);
        if (!$this->tableColumnExists($tableName, $oldColumnName, $schemaName)) {
            throw new \Zend_Db_Exception(sprintf(
                'Column "%s" does not exist in table "%s".',
                $oldColumnName,
                $tableName
            ));
        }
        $table = $this->quoteIdentifier($this->_getTableName($tableName, $schemaName));

        // As in MySQL, the new definition alone decides whether the column keeps ON UPDATE.
        $this->dropOnUpdateTimestamp($this->_getTableName($tableName, $schemaName), $oldColumnName);
        if ($oldColumnName !== $newColumnName) {
            $this->query(sprintf(
                'ALTER TABLE %s RENAME COLUMN %s TO %s',
                $table,
                $this->quoteIdentifier($oldColumnName),
                $this->quoteIdentifier($newColumnName)
            ));
        }

        $result = is_array($definition)
            ? $this->changeColumnAttributes($table, $newColumnName, $definition)
            : $this->query(sprintf(
                'ALTER TABLE %s ALTER COLUMN %s TYPE %s',
                $table,
                $this->quoteIdentifier($newColumnName),
                $this->translateRawTypeString($definition)
            ));
        if (is_array($definition)) {
            $this->addOnUpdateTimestamp(
                $this->_getTableName($tableName, $schemaName),
                $newColumnName,
                $definition
            );
        }

        if ($flushData) {
            $this->showTableStatus($tableName, $schemaName);
        }
        $this->resetDdlCache($tableName, $schemaName);
        return $result;
    }

    /**
     * Create the triggers of a column that is updated automatically
     *
     * @param string $tableName
     * @param string $columnName
     * @param array $options
     * @return void
     */
    private function addOnUpdateTimestamp(string $tableName, string $columnName, array $options): void
    {
        if (!$this->columnBuilder->isUpdatedAutomatically(array_change_key_case($options, CASE_UPPER))) {
            return;
        }
        foreach (OnUpdateTimestamp::createStatements($tableName, $columnName) as $sql) {
            $this->query($sql);
        }
    }

    /**
     * Drop the triggers of a column that is updated automatically
     *
     * @param string $tableName
     * @param string $columnName
     * @return void
     */
    private function dropOnUpdateTimestamp(string $tableName, string $columnName): void
    {
        foreach (OnUpdateTimestamp::dropStatements($tableName, $columnName) as $sql) {
            $this->query($sql);
        }
    }

    /**
     * Change the type, default and nullability of a column
     *
     * @param string $quotedTable
     * @param string $columnName
     * @param array $options
     * @return mixed
     */
    private function changeColumnAttributes(string $quotedTable, string $columnName, array $options)
    {
        $options = array_change_key_case($options, CASE_UPPER);
        $ddlType = $options['TYPE'] ?? ($options['COLUMN_TYPE'] ?? null);
        $pgType = $this->types->toPostgres($ddlType, $options);
        $quotedColumn = $this->quoteIdentifier($columnName);

        $this->query(sprintf('ALTER TABLE %s ALTER COLUMN %s TYPE %s', $quotedTable, $quotedColumn, $pgType));

        $nullable = array_key_exists('NULLABLE', $options) ? (bool) $options['NULLABLE'] : true;
        $this->query(sprintf(
            'ALTER TABLE %s ALTER COLUMN %s %s',
            $quotedTable,
            $quotedColumn,
            $nullable ? 'DROP NOT NULL' : 'SET NOT NULL'
        ));

        if (!empty($options['IDENTITY']) || !empty($options['AUTO_INCREMENT'])) {
            return $this->query(sprintf(
                'ALTER TABLE %s ALTER COLUMN %s ADD GENERATED BY DEFAULT AS IDENTITY',
                $quotedTable,
                $quotedColumn
            ));
        }

        $hasDefault = array_key_exists('DEFAULT', $options) && $options['DEFAULT'] !== false;
        if (str_starts_with($pgType, 'timestamp')) {
            $defaultClause = ltrim($this->columnBuilder->timestampDefault(
                $hasDefault ? $options['DEFAULT'] : null,
                $nullable
            ));
        } elseif ($hasDefault) {
            $defaultClause = ltrim($this->columnBuilder->explicitDefault($options['DEFAULT']));
        } elseif (!$nullable) {
            $defaultClause = ltrim($this->columnBuilder->implicitNotNullDefault($pgType));
        } else {
            $defaultClause = '';
        }
        if ($defaultClause === '') {
            return $this->query(sprintf('ALTER TABLE %s ALTER COLUMN %s DROP DEFAULT', $quotedTable, $quotedColumn));
        }
        return $this->query(sprintf('ALTER TABLE %s ALTER COLUMN %s SET %s', $quotedTable, $quotedColumn, $defaultClause));
    }

    /**
     * @inheritdoc
     */
    public function modifyColumn($tableName, $columnName, $definition, $flushData = false, $schemaName = null)
    {
        $this->getSchemaListener()->modifyColumn($tableName, $columnName, $definition);
        if (!$this->tableColumnExists($tableName, $columnName, $schemaName)) {
            throw new \Zend_Db_Exception(sprintf('Column "%s" does not exist in table "%s".', $columnName, $tableName));
        }
        $table = $this->quoteIdentifier($this->_getTableName($tableName, $schemaName));
        $this->dropOnUpdateTimestamp($this->_getTableName($tableName, $schemaName), $columnName);
        $result = is_array($definition)
            ? $this->changeColumnAttributes($table, $columnName, $definition)
            : $this->query(sprintf(
                'ALTER TABLE %s ALTER COLUMN %s TYPE %s',
                $table,
                $this->quoteIdentifier($columnName),
                $this->translateRawTypeString($definition)
            ));
        if (is_array($definition)) {
            $this->addOnUpdateTimestamp($this->_getTableName($tableName, $schemaName), $columnName, $definition);
        }
        if ($flushData) {
            $this->showTableStatus($tableName, $schemaName);
        }
        $this->resetDdlCache($tableName, $schemaName);
        return $result;
    }

    /**
     * Translates a bare MySQL type keyword (e.g. 'mediumtext', 'INT(10) UNSIGNED') to its
     * Postgres equivalent, for the string-$definition overload of changeColumn()/
     * modifyColumn() (AdapterInterface's legacy, non-declarative-schema DDL API - still
     * called directly by a handful of core/setup callers, e.g. setup/src/Magento/Setup/
     * Model/Installer.php's flag_data mediumtext upgrade fixup). Reuses TypeMapper's own
     * keyword-replacement table rather than duplicating it - same source the declarative-
     * schema MODIFY COLUMN path (MysqlToPostgres::translateFragment()) draws from.
     *
     * @param string $definition
     * @return string
     */
    private function translateRawTypeString(string $definition): string
    {
        foreach ($this->types->keywordReplacements() as [$pattern, $replacement]) {
            $definition = preg_replace($pattern, $replacement, $definition);
        }
        return $definition;
    }

    /**
     * @inheritdoc
     */
    public function modifyColumnByDdl($tableName, $columnName, $definition, $flushData = false, $schemaName = null)
    {
        $definition = array_change_key_case($definition, CASE_UPPER);
        if (array_key_exists('DEFAULT', $definition) && $definition['DEFAULT'] === null) {
            unset($definition['DEFAULT']);
        }
        return $this->modifyColumn($tableName, $columnName, $definition, $flushData, $schemaName);
    }

    // -----------------------------------------------------------------
    // DDL: indexes / foreign keys
    // -----------------------------------------------------------------

    /**
     * @inheritdoc
     */
    public function addIndex(
        $tableName,
        $indexName,
        $fields,
        $indexType = AdapterInterface::INDEX_TYPE_INDEX,
        $schemaName = null
    ) {
        $this->getSchemaListener()->addIndex($tableName, $indexName, $fields, $indexType);
        $columns = $this->describeTable($tableName, $schemaName);
        if (!is_array($fields)) {
            $fields = [$fields];
        }
        $fieldSql = [];
        foreach ($fields as $field) {
            if (!isset($columns[$field])) {
                throw new \Zend_Db_Exception(sprintf(
                    'There is no field "%s" that you are trying to create an index on "%s"',
                    $field,
                    $tableName
                ));
            }
            $fieldSql[] = $this->quoteIdentifier($field);
        }
        $cols = implode(',', $fieldSql);
        $table = $this->quoteIdentifier($this->_getTableName($tableName, $schemaName));
        $quotedName = $this->quoteIdentifier($indexName);
        $type = strtolower((string) $indexType);
        if ($type === AdapterInterface::INDEX_TYPE_PRIMARY) {
            $this->query(sprintf('ALTER TABLE %s ADD PRIMARY KEY (%s)', $table, $cols));
        } elseif ($type === AdapterInterface::INDEX_TYPE_FULLTEXT) {
            $this->query(sprintf('DROP INDEX IF EXISTS %s', $quotedName));
            $this->query(TextSearchIndex::createSql($indexName, $table, $fields));
        } else {
            $unique = $type === AdapterInterface::INDEX_TYPE_UNIQUE ? 'UNIQUE ' : '';
            $this->query(sprintf('DROP INDEX IF EXISTS %s', $quotedName));
            $this->query(sprintf('CREATE %sINDEX %s ON %s (%s)', $unique, $quotedName, $table, $cols));
        }
        $this->resetDdlCache($tableName, $schemaName);
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function dropIndex($tableName, $keyName, $schemaName = null)
    {
        $this->getSchemaListener()->dropIndex($tableName, $keyName, 'index');
        $indexes = $this->getIndexList($tableName, $schemaName);
        $index = $indexes[strtoupper($keyName)] ?? $indexes[$keyName] ?? null;
        $relation = $this->quoteIdentifier($index['RELATION_NAME'] ?? $keyName);
        $table = $this->quoteIdentifier($this->_getTableName($tableName, $schemaName));
        if (!empty($index['IS_CONSTRAINT'])) {
            $this->query(sprintf('ALTER TABLE %s DROP CONSTRAINT IF EXISTS %s', $table, $relation));
        } else {
            $this->query(sprintf('DROP INDEX IF EXISTS %s', $relation));
        }
        $this->resetDdlCache($tableName, $schemaName);
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function getIndexName($tableName, $fields, $indexType = '')
    {
        if (is_array($fields)) {
            $fields = implode('_', $fields);
        }
        $prefix = match (strtolower((string) $indexType)) {
            AdapterInterface::INDEX_TYPE_UNIQUE => 'unq_',
            AdapterInterface::INDEX_TYPE_FULLTEXT => 'fti_',
            default => 'idx_',
        };
        return strtoupper(ExpressionConverter::shortenEntityName($tableName . '_' . $fields, $prefix));
    }

    /**
     * @inheritdoc
     */
    public function addForeignKey(
        $fkName,
        $tableName,
        $columnName,
        $refTableName,
        $refColumnName,
        $onDelete = AdapterInterface::FK_ACTION_CASCADE,
        $purge = false,
        $schemaName = null,
        $refSchemaName = null
    ) {
        $this->dropForeignKey($tableName, $fkName, $schemaName);
        if ($purge) {
            $this->purgeOrphanRecords($tableName, $columnName, $refTableName, $refColumnName, $onDelete);
        }
        $result = $this->query(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT %s FOREIGN KEY (%s) REFERENCES %s (%s) ON DELETE %s',
            $this->quoteIdentifier($this->_getTableName($tableName, $schemaName)),
            $this->quoteIdentifier($fkName),
            $this->quoteIdentifier($columnName),
            $this->quoteIdentifier($this->_getTableName($refTableName, $refSchemaName)),
            $this->quoteIdentifier($refColumnName),
            $this->tableSql->ddlAction($onDelete)
        ));
        $this->resetDdlCache($tableName, $schemaName);
        return $result;
    }

    /**
     * @inheritdoc
     */
    public function dropForeignKey($tableName, $fkName, $schemaName = null)
    {
        $foreignKeys = $this->getForeignKeys($tableName, $schemaName);
        $fkName = $fkName !== null ? strtoupper((string) $fkName) : '';
        if (str_starts_with($fkName, 'FK_')) {
            $fkName = substr($fkName, 3);
        }
        $table = $this->quoteIdentifier($this->_getTableName($tableName, $schemaName));
        foreach ([$fkName, 'FK_' . $fkName] as $key) {
            if (!isset($foreignKeys[$key])) {
                continue;
            }
            $this->query(sprintf(
                'ALTER TABLE %s DROP CONSTRAINT IF EXISTS %s',
                $table,
                $this->quoteIdentifier($foreignKeys[$key]['FK_NAME'])
            ));
            $this->resetDdlCache($tableName, $schemaName);
            $this->getSchemaListener()->dropForeignKey($tableName, $fkName);
        }
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function getForeignKeyName($priTableName, $priColumnName, $refTableName, $refColumnName)
    {
        $fkName = sprintf('%s_%s_%s_%s', $priTableName, $priColumnName, $refTableName, $refColumnName);
        return strtoupper(ExpressionConverter::shortenEntityName($fkName, 'fk_'));
    }

    /**
     * @inheritdoc
     */
    public function disableTableKeys($tableName, $schemaName = null)
    {
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function enableTableKeys($tableName, $schemaName = null)
    {
        return $this;
    }

    // -----------------------------------------------------------------
    // Triggers
    // -----------------------------------------------------------------

    /**
     * @inheritdoc
     */
    public function getTriggerName($tableName, $time, $event)
    {
        return ExpressionConverter::shortenEntityName('trg_' . $tableName . '_' . $time . '_' . $event, 'trg_');
    }

    /**
     * @inheritdoc
     */
    public function createTrigger(Trigger $trigger)
    {
        if (!$trigger->getStatements()) {
            throw new \Zend_Db_Exception('Trigger ' . $trigger->getName() . ' has not statements available');
        }
        // PgCompat: no general SQL-text rewrite here (see query()'s docblock) - only
        // these trigger-body substitutions (INSERT IGNORE, SET NEW., <=>) are applied.
        $statements = implode("\n", $trigger->getStatements());
        $statements = preg_replace('/\bINSERT IGNORE\b/i', 'INSERT', $statements);
        $statements = preg_replace('/\bSET\s+NEW\./i', 'NEW.', $statements);
        $statements = str_replace('<=>', ' IS NOT DISTINCT FROM ', $statements);
        $return = strtoupper($trigger->getEvent()) === 'DELETE' ? 'OLD' : 'NEW';
        $fn = 'fn_' . preg_replace('/[^A-Za-z0-9_]/', '_', $trigger->getName());
        $this->query(sprintf(
            "CREATE OR REPLACE FUNCTION %s() RETURNS trigger AS \$\$\nBEGIN\n%s\nRETURN %s;\nEND;\n\$\$ LANGUAGE plpgsql",
            $this->quoteIdentifier($fn),
            $statements,
            $return
        ));
        // Core compares its own text with the stored one (Mview\TriggerCleaner) and rebuilds the trigger if they differ.
        $this->query(sprintf(
            'COMMENT ON FUNCTION %s() IS %s',
            $this->quoteIdentifier($fn),
            $this->quote(implode(PHP_EOL, $trigger->getStatements()))
        ));
        $this->dropTrigger($trigger->getName());
        return $this->query(sprintf(
            'CREATE TRIGGER %s %s %s ON %s FOR EACH ROW EXECUTE FUNCTION %s()',
            $this->quoteIdentifier($trigger->getName()),
            $trigger->getTime(),
            $trigger->getEvent(),
            $this->quoteIdentifier($trigger->getTable()),
            $this->quoteIdentifier($fn)
        ));
    }

    /**
     * @inheritdoc
     */
    public function dropTrigger($triggerName, $schemaName = null)
    {
        if (empty($triggerName)) {
            throw new \InvalidArgumentException('Trigger name is not defined');
        }
        $rows = $this->fetchAll(
            'SELECT c.relname AS table_name FROM pg_trigger t
             JOIN pg_class c ON c.oid = t.tgrelid
             WHERE t.tgname = ' . $this->quote($triggerName) . ' AND NOT t.tgisinternal'
        );
        foreach ($rows as $row) {
            $this->query(sprintf(
                'DROP TRIGGER IF EXISTS %s ON %s',
                $this->quoteIdentifier($triggerName),
                $this->quoteIdentifier($row['table_name'])
            ));
        }
        return true;
    }

    // -----------------------------------------------------------------
    // Insert / update / delete
    // -----------------------------------------------------------------

    /**
     * Get the table name without quotes
     *
     * @param mixed $table
     * @return string
     */
    private function bareTableName($table): string
    {
        return is_string($table) ? trim($table, '"') : (string) $table;
    }

    /**
     * @inheritdoc
     */
    public function insert($table, array $bind)
    {
        $describe = $this->describeTable($this->bareTableName($table));
        $bind = $this->bindCoercer->coerce($describe, $bind);
        $bind = $this->bindCoercer->omitNullIdentity($describe, $bind);
        if (!$bind) {
            // MySQL accepts "INSERT INTO t () VALUES ()"; order number sequences rely on it.
            return $this->query('INSERT INTO ' . $this->quoteIdentifier($table, true) . ' DEFAULT VALUES')->rowCount();
        }
        return parent::insert($table, $bind);
    }

    /**
     * @inheritdoc
     */
    public function update($table, array $bind, $where = '')
    {
        return parent::update(
            $table,
            $this->bindCoercer->coerce($this->describeTable($this->bareTableName($table)), $bind),
            $where
        );
    }

    /**
     * Get the placeholders of a row and add its values to the bind
     *
     * @param mixed $row
     * @param array $bind
     * @return string
     */
    private function prepareInsertData($row, array &$bind): string
    {
        $row = (array) $row;
        $line = [];
        foreach ($row as $value) {
            if ($value instanceof \Zend_Db_Expr) {
                $line[] = $value->__toString();
            } else {
                $line[] = '?';
                $bind[] = $value;
            }
        }
        return implode(', ', $line);
    }

    /**
     * @inheritdoc
     */
    public function insertMultiple($table, array $data)
    {
        $row = reset($data);
        if (!is_array($row)) {
            return $this->insert($table, $data);
        }
        if (count($data) === 1) {
            return $this->insert($table, $row);
        }
        $idColumn = $this->generatedIdColumn($table, $data);
        if ($idColumn !== null && count($row) > 1) {
            foreach ($data as $key => $row) {
                unset($data[$key][$idColumn]);
            }
        }
        $bind = [];
        $sql = $this->insertRowsSql($table, $data, $bind);
        if ($idColumn === null) {
            return $this->query($sql, $bind)->rowCount();
        }
        $statement = $this->query($sql . NonStrictInsert::RETURNING . $this->quoteIdentifier($idColumn), $bind);
        $this->firstInsertedId = (string) $statement->fetchColumn();
        return $statement->rowCount();
    }

    /**
     * The identity column, when the database numbers every one of the rows.
     *
     * @param mixed $table
     * @param array $rows
     * @return string|null
     */
    private function generatedIdColumn($table, array $rows): ?string
    {
        foreach ($this->describeTable($this->bareTableName($table)) as $name => $column) {
            if (!empty($column['IDENTITY'])) {
                return array_filter(array_column($rows, $name), static fn ($id) => $id !== null && $id !== '') ? null : $name;
            }
        }
        return null;
    }

    /**
     * @inheritdoc
     */
    public function insertArray($table, array $columns, array $data, $strategy = 0)
    {
        // A single-column call (e.g. MysqlMq\Setup\Recurring::install()'s
        // insertArray($table, ['name'], $queueNames)) passes $data as a flat array of
        // bare scalars, not one sub-array per row - array_combine($columns, $row) would
        // throw ("must be of type array, string given") without the (array) cast below.
        // Mirrors prepareInsertData()'s identical (array) $row handling for the same
        // single-vs-multi-column ambiguity.
        $rows = [];
        foreach ($data as $row) {
            if (count((array) $row) !== count($columns)) {
                throw new \Zend_Db_Exception('Invalid data for insert');
            }
            $rows[] = array_combine($columns, (array) $row);
        }
        if (!$rows) {
            return 0;
        }
        if ($strategy === self::INSERT_ON_DUPLICATE || $strategy === self::REPLACE) {
            return $this->insertOnDuplicate($table, $rows, $columns);
        }
        if ($strategy === self::INSERT_IGNORE) {
            $bind = [];
            $sql = $this->insertRowsSql($table, $rows, $bind) . UpsertBuilder::IGNORE;
            return $this->query($sql, array_values($bind))->rowCount();
        }
        return $this->insertMultiple($table, $rows);
    }

    /**
     * Build an insert of several rows
     *
     * @param string $table
     * @param array $rows
     * @param array $bind
     * @return string
     */
    private function insertRowsSql(string $table, array $rows, array &$bind): string
    {
        $describe = $this->describeTable($this->bareTableName($table));
        $values = [];
        $columns = array_flip(array_keys(reset($rows)));
        foreach ($rows as $row) {
            if (array_diff_key($columns, $row)) {
                throw new \Zend_Db_Exception('Invalid data for insert');
            }
            // Every row in the column order of the first one.
            $row = array_replace($columns, array_intersect_key($row, $columns));
            $row = $this->bindCoercer->coerce($describe, $row);
            $generated = array_diff_key($row, $this->bindCoercer->omitNullIdentity($describe, $row));
            foreach (array_keys($generated) as $column) {
                $row[$column] = new \Zend_Db_Expr('DEFAULT');
            }
            $values[] = '(' . $this->prepareInsertData($row, $bind) . ')';
        }
        return sprintf(
            'INSERT INTO %s (%s) VALUES %s',
            $this->quoteIdentifier($table),
            implode(',', array_map([$this, 'quoteIdentifier'], array_keys(reset($rows)))),
            implode(', ', $values)
        );
    }

    /**
     * @inheritdoc
     */
    public function insertForce($table, array $bind)
    {
        return $this->insert($table, $bind);
    }

    /**
     * Insert rows and update those that exist, with ON CONFLICT
     *
     * @param mixed $table
     * @param array $data
     * @param array $fields
     */
    public function insertOnDuplicate($table, array $data, array $fields = [])
    {
        $describe = $this->describeTable($this->bareTableName($table));
        $rows = is_array(reset($data)) ? $data : [$data];
        $cols = array_keys(reset($rows));
        $bind = [];
        if (empty($fields)) {
            $fields = $cols;
        }
        $conflict = $this->upsertBuilder->conflictTarget($this, $table, $cols);
        $identity = array_filter($describe, static fn (array $column) => !empty($column['IDENTITY']));
        $hasNewIds = (bool) array_diff_key($identity, array_filter(reset($rows), static fn ($value) => $value !== null));
        $insertSql = $this->insertRowsSql(
            $table,
            $this->upsertBuilder->inKeyOrder($rows, $conflict, $hasNewIds),
            $bind
        );
        if ($conflict) {
            $conflictSet = array_map('strtolower', $conflict);
            $updates = [];
            $expressions = [];
            $generated = array_diff_key(reset($rows), $this->bindCoercer->omitNullIdentity($describe, reset($rows)));
            foreach ($fields as $k => $v) {
                if (is_int($k) && is_string($v) && array_key_exists($v, $generated)) {
                    // The row that is already there keeps its id.
                    continue;
                }
                if (is_string($k) && $v !== $k) {
                    $expressions[$k] = $this->upsertBuilder->updateExpression(
                        match (true) {
                            $v instanceof \Zend_Db_Expr => (string) $v,
                            $v instanceof \PhpDb\Sql\Expression => $v->getExpression(),
                            is_string($v) => 'VALUES(' . $v . ')',
                            default => (string) $this->quote($v),
                        },
                        $this->bareTableName($table),
                        array_keys($describe)
                    );
                    continue;
                }
                $field = is_string($k) ? $k : $v;
                if (!is_string($field) || (is_int($k) && in_array(strtolower($field), $conflictSet, true))) {
                    continue;
                }
                $updates[] = $field;
            }
            $insertSql .= $this->upsertBuilder->onConflictClause($conflict, $updates, $expressions);
        }
        return $this->query($insertSql, array_values($bind))->rowCount();
    }

    /**
     * @inheritdoc
     */
    public function insertFromSelect(Select $select, $table, array $fields = [], $mode = false)
    {
        $countFieldsInSelect = count($select->getPart(Select::COLUMNS));
        if (empty($fields) && $countFieldsInSelect > 1) {
            $fields = array_slice(array_keys($this->describeTable($table)), 0, $countFieldsInSelect);
        }
        $query = sprintf('INSERT INTO %s', $this->quoteIdentifier($table));
        if ($fields) {
            $query .= sprintf(' (%s)', implode(', ', array_map([$this, 'quoteIdentifier'], $fields)));
        }
        $query .= ' ' . $select->assemble();

        if ($mode === self::INSERT_IGNORE) {
            return $query . UpsertBuilder::IGNORE;
        }
        if ($mode !== self::INSERT_ON_DUPLICATE && $mode !== self::REPLACE) {
            return $query;
        }
        $conflict = $this->upsertBuilder->conflictTarget($this, $table, $fields ?: array_keys($this->describeTable($table)));
        if (!$conflict) {
            return $query;
        }
        $updateFields = $fields;
        if (!$updateFields) {
            foreach ($this->describeTable($table) as $column) {
                if (empty($column['PRIMARY'])) {
                    $updateFields[] = $column['COLUMN_NAME'];
                }
            }
        }
        return $query . $this->upsertBuilder->onConflictClause($conflict, $updateFields);
    }

    /**
     * Built directly from the Select's structured FROM/COLUMNS/WHERE parts rather
     * than assembling MySQL's UPDATE ... JOIN syntax: Postgres's UPDATE ... FROM
     * takes a plain table list plus a WHERE join condition, not a JOIN clause, so
     * each Select part maps onto its own piece of that shape instead of one
     * combined MySQL-style statement being translated as text.
     *
     * @param Select $select
     * @param mixed $table
     */
    public function updateFromSelect(Select $select, $table)
    {
        return $this->selectWriteSql->updateFromSelect($this, $select, $table);
    }

    /**
     * A NOT EXISTS subquery rather than MySQL's LEFT JOIN ... IS NULL anti-join -
     * portable to both the DELETE and UPDATE ... SET NULL cases below without
     * relying on Postgres's own JOIN-based DELETE/UPDATE ... USING syntax matching
     * MySQL's shape column-for-column.
     *
     * @param mixed $tableName
     * @param mixed $columnName
     * @param mixed $refTableName
     * @param mixed $refColumnName
     * @param mixed $onDelete
     * @return mixed
     */
    public function purgeOrphanRecords(
        $tableName,
        $columnName,
        $refTableName,
        $refColumnName,
        $onDelete = AdapterInterface::FK_ACTION_CASCADE
    ) {
        $onDelete = strtoupper($onDelete);
        $table = $this->quoteIdentifier($tableName);
        $refTable = $this->quoteIdentifier($refTableName);
        $column = $this->quoteIdentifier($columnName);
        $refColumn = $this->quoteIdentifier($refColumnName);
        $notExists = sprintf('NOT EXISTS (SELECT 1 FROM %s AS r WHERE r.%s = p.%s)', $refTable, $refColumn, $column);

        if ($onDelete === AdapterInterface::FK_ACTION_CASCADE || $onDelete === AdapterInterface::FK_ACTION_RESTRICT) {
            $this->query(sprintf('DELETE FROM %s AS p WHERE %s', $table, $notExists));
        } elseif ($onDelete === AdapterInterface::FK_ACTION_SET_NULL) {
            $this->query(sprintf('UPDATE %s AS p SET %s = NULL WHERE %s', $table, $column, $notExists));
        }
        return $this;
    }

    /**
     * $table may be the real table name or one of the Select's own correlation
     * aliases (core callers pass both), so the loop below resolves which FROM part
     * it actually refers to before building the outer DELETE - which needs its own
     * explicit alias so a self-referencing subquery (WHERE ... IN (subselect on the
     * same table)) can distinguish the row being deleted from the rows being
     * scanned.
     *
     * @param Select $select
     * @param mixed $table
     */
    public function deleteFromSelect(Select $select, $table)
    {
        return $this->selectWriteSql->deleteFromSelect($this, $select, $table);
    }

    /**
     * @inheritdoc
     */
    public function selectsByRange($rangeField, Select $select, $stepCount = 100)
    {
        $queries = [];
        foreach ($this->getQueryGenerator()->generate($rangeField, $select, $stepCount) as $query) {
            $queries[] = $query;
        }
        return $queries;
    }

    // -----------------------------------------------------------------
    // SQL expressions
    // -----------------------------------------------------------------

    /**
     * @inheritdoc
     */
    public function getTableName($tableName)
    {
        return ExpressionConverter::shortenEntityName($tableName, 't_');
    }

    /**
     * @inheritdoc
     */
    public function getCheckSql($expression, $true, $false)
    {
        // MySQL accepts a number as a condition, so core sometimes passes only the name of a column.
        if (preg_match('/^\s*[\w."`]+\s*$/', (string) $expression)) {
            $expression .= ' != 0';
        }
        return $this->sqlExpressions->check($expression, $true, $false);
    }

    /**
     * Check whether an expression was built by this adapter
     *
     * @param string $sql
     * @return bool
     */
    public function isGeneratedExpression(string $sql): bool
    {
        return $this->sqlExpressions->isGenerated($sql);
    }

    /**
     * @inheritdoc
     */
    public function getIfNullSql($expression, $value = 0)
    {
        return $this->sqlExpressions->ifNull($expression, $value);
    }

    /**
     * @inheritdoc
     */
    public function getCaseSql($valueName, $casesResults, $defaultValue = null)
    {
        return $this->sqlExpressions->caseSql($valueName, $casesResults, $defaultValue);
    }

    /**
     * @inheritdoc
     */
    public function getConcatSql(array $data, $separator = null)
    {
        return $this->sqlExpressions->concat($this, $data, $separator);
    }

    /**
     * @inheritdoc
     */
    public function getLengthSql($string)
    {
        return $this->sqlExpressions->length($string);
    }

    /**
     * MySQL GROUP_CONCAT() as string_agg().
     *
     * @param mixed $expression
     * @param mixed $separator
     * @param mixed $orderBy
     * @param mixed $distinct
     */
    public function getGroupConcatSql($expression, $separator = ',', $orderBy = null, $distinct = false)
    {
        return $this->sqlExpressions->groupConcat($this, $expression, $separator, $orderBy, $distinct);
    }

    /**
     * MySQL FIELD() as CASE.
     *
     * @param mixed $expression
     * @param array $values
     */
    public function getFieldSql($expression, array $values)
    {
        $quoted = [];
        foreach ($values as $value) {
            if ($value === '' || $value === null) {
                continue;
            }
            $quoted[] = $value instanceof \Zend_Db_Expr ? (string) $value : $this->quote($value);
        }
        if (!$quoted) {
            return new \Zend_Db_Expr('NULL');
        }
        return $this->sqlExpressions->field($expression, $quoted);
    }

    /**
     * @inheritdoc
     */
    public function castToText($expression): \Zend_Db_Expr
    {
        return new \Zend_Db_Expr('(' . $expression . ')::text');
    }

    /**
     * @inheritdoc
     */
    public function getLeastSql(array $data)
    {
        return $this->sqlExpressions->least($data);
    }

    /**
     * @inheritdoc
     */
    public function getGreatestSql(array $data)
    {
        return $this->sqlExpressions->greatest($data);
    }

    /**
     * @inheritdoc
     */
    public function getDateAddSql($date, $interval, $unit)
    {
        return $this->sqlExpressions->dateAdd($date, $interval, $unit);
    }

    /**
     * @inheritdoc
     */
    public function getDateSubSql($date, $interval, $unit)
    {
        return $this->sqlExpressions->dateSub($date, $interval, $unit);
    }

    /**
     * @inheritdoc
     */
    public function getDateFormatSql($date, $format)
    {
        return $this->sqlExpressions->dateFormat($this, $date, $format);
    }

    /**
     * @inheritdoc
     */
    public function getDatePartSql($date)
    {
        return $this->sqlExpressions->datePart($date);
    }

    /**
     * @inheritdoc
     */
    public function getSubstringSql($stringExpression, $pos, $len = null)
    {
        return $this->sqlExpressions->substring($stringExpression, $pos, $len);
    }

    /**
     * @inheritdoc
     */
    public function getStandardDeviationSql($expressionField)
    {
        return $this->sqlExpressions->standardDeviation($expressionField);
    }

    /**
     * @inheritdoc
     */
    public function getDateExtractSql($date, $unit)
    {
        return $this->sqlExpressions->dateExtract($date, $unit);
    }

    /**
     * @inheritdoc
     */
    public function orderRand(Select $select, $field = null)
    {
        $select->order(new \Zend_Db_Expr('RANDOM()'));
        return $this;
    }

    /**
     * TemporaryTableService createFromSelect() uses MySQL ENGINE/IGNORE form.
     * Postgres is CREATE TEMPORARY TABLE ... AS SELECT (inline indexes ignored;
     * CatalogUrlRewrite callers pass an empty list).
     *
     * @param mixed $name
     * @param array $indexStatements
     * @param Select $select
     * @param mixed $dbEngine
     */
    public function createTemporaryTableFromSelect($name, array $indexStatements, Select $select, $dbEngine = 'innodb')
    {
        $source = (string) $select;
        $indexes = [];
        foreach ($indexStatements as $statement) {
            // For example: PRIMARY KEY("id"), UNIQUE "UNQ_A"("a","b"), INDEX "A" USING HASH("a")
            if (!preg_match('/^(PRIMARY KEY|UNIQUE)?.*?\(([^()]+)\)$/is', $statement, $m)) {
                throw new \InvalidArgumentException('Unknown index: ' . $statement);
            }
            if ($m[1] !== '') {
                // MySQL keeps one row for each key: CREATE TABLE ... IGNORE.
                $source = "SELECT DISTINCT ON ($m[2]) * FROM ($source) AS source";
            }
            $indexes[] = sprintf(
                'CREATE %sINDEX ON %s (%s)',
                $m[1] === '' ? '' : 'UNIQUE ',
                $this->quoteIdentifier($name),
                $m[2]
            );
        }
        $result = $this->query(
            sprintf('CREATE TEMPORARY TABLE %s AS %s', $this->quoteIdentifier($name), $source),
            $select->getBind()
        );
        foreach ($indexes as $index) {
            $this->query($index);
        }
        return $result;
    }

    /**
     * @inheritdoc
     */
    public function forUpdate($sql)
    {
        return sprintf('%s FOR UPDATE', $sql);
    }

    /**
     * @inheritdoc
     */
    public function supportStraightJoin()
    {
        return false;
    }

    /**
     * @inheritdoc
     */
    public function formatDate($date, $includeTime = true)
    {
        return $this->sqlExpressions->formatDate($this, $date, $includeTime);
    }

    /**
     * @inheritdoc
     */
    public function prepareColumnValue(array $column, $value)
    {
        return $this->sqlExpressions->prepareColumnValue($this, $column, $value);
    }

    /**
     * @inheritdoc
     */
    public function prepareSqlCondition($fieldName, $condition)
    {
        return $this->sqlExpressions->prepareSqlCondition($this, $fieldName, $condition);
    }

    /**
     * @inheritdoc
     */
    public function startSetup()
    {
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function endSetup()
    {
        return $this;
    }
}
