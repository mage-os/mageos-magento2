<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\Framework\Setup\Declaration\Schema\Db\MySQL\DDL\Triggers;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Magento\Framework\Setup\Declaration\Schema\Db\DDLTriggerInterface;
use Magento\Framework\Setup\Declaration\Schema\Dto\Table;
use Magento\Framework\Setup\Declaration\Schema\ElementHistory;
use Psr\Log\LoggerInterface;

/**
 * Used to migrate all the data from one table to another one
 *
 * Values are copied into the columns with the same name, so the order of the columns doesn't matter. If the copy
 * fails, the new table is dropped again and the old one is left as it is, so the next run can retry. If the old
 * table doesn't exist, there is nothing to migrate, which is logged.
 */
class MigrateDataFromAnotherTable implements DDLTriggerInterface
{
    /**
     * Pattern with which we can match whether we can apply and use this trigger or not.
     */
    const MATCH_PATTERN = '/migrateDataFromAnotherTable\(([^\)]+)\)/';

    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * Constructor.
     *
     * @param ResourceConnection $resourceConnection
     * @param LoggerInterface|null $logger
     */
    public function __construct(ResourceConnection $resourceConnection, ?LoggerInterface $logger = null)
    {
        $this->resourceConnection = $resourceConnection;
        $this->logger = $logger ?? ObjectManager::getInstance()->get(LoggerInterface::class);
    }

    /**
     * @inheritdoc
     */
    public function isApplicable(string $statement) : bool
    {
        return (bool) preg_match(self::MATCH_PATTERN, $statement);
    }

    /**
     * @inheritdoc
     */
    public function getCallback(ElementHistory $tableHistory) : callable
    {
        /** @var Table $table */
        $table = $tableHistory->getNew();
        preg_match(self::MATCH_PATTERN, $table->getOnCreate(), $matches);
        return function () use ($table, $matches) {
            $tableName = $table->getName();
            $oldTableName = $this->resourceConnection->getTableName($matches[1]);
            $adapter = $this->resourceConnection->getConnection($table->getResource());
            // The schema writer changes tables with plain SQL, so the cached description of a table can be outdated.
            $adapter->resetDdlCache($oldTableName);
            if (!$adapter->isTableExists($oldTableName)) {
                // Nothing to migrate, for example when the module is installed after the table was renamed. Logged,
                // because a misspelled table name or a table on another connection ends up here, too.
                $this->logger->notice(
                    sprintf(
                        'No data was migrated to table "%s" because table "%s" doesn\'t exist in resource "%s".',
                        $tableName,
                        $oldTableName,
                        $table->getResource()
                    )
                );
                return;
            }
            try {
                $columns = $this->mapColumns(
                    array_keys($adapter->describeTable($oldTableName)),
                    $oldTableName,
                    $table
                );
                $select = $adapter->select()->from($oldTableName, $columns);
                $adapter->query($adapter->insertFromSelect($select, $tableName, array_keys($columns)));
            } catch (\Throwable $exception) {
                // Otherwise the next run would find the new table, skip this migration and drop the old table.
                try {
                    $adapter->dropTable($tableName);
                } catch (\Throwable $dropException) {
                    // setup:upgrade shows only the message of this exception, so it names both errors.
                    throw new \RuntimeException(
                        sprintf(
                            'The data of table "%1$s" couldn\'t be migrated to table "%2$s", and table "%2$s" '
                            . 'couldn\'t be dropped afterwards. Drop table "%2$s" before you run setup:upgrade '
                            . 'again, or table "%1$s" is dropped with its data.' . PHP_EOL
                            . 'Migration error: %3$s' . PHP_EOL . 'Drop error: %4$s',
                            $oldTableName,
                            $tableName,
                            $exception->getMessage(),
                            $dropException->getMessage()
                        ),
                        0,
                        $exception
                    );
                }
                throw $exception;
            }
        };
    }

    /**
     * Map each column of the old table to the column of the new table with the same name
     *
     * Names are compared case-insensitively, like MySQL does.
     *
     * @param string[] $oldColumnNames
     * @param string $oldTableName
     * @param Table $table
     * @return array<string, string> Column names of the old table, keyed by the column names of the new table
     * @throws LocalizedException If the new table lacks a column of the old one, whose values would be lost
     */
    private function mapColumns(array $oldColumnNames, string $oldTableName, Table $table): array
    {
        $newColumnNames = [];
        foreach ($table->getColumns() as $column) {
            $newColumnNames[strtolower($column->getName())] = $column->getName();
        }

        $columns = [];
        $missingColumnNames = [];
        foreach ($oldColumnNames as $oldColumnName) {
            $newColumnName = $newColumnNames[strtolower($oldColumnName)] ?? null;
            if ($newColumnName === null) {
                $missingColumnNames[] = $oldColumnName;
            } else {
                $columns[$newColumnName] = $oldColumnName;
            }
        }
        if ($missingColumnNames) {
            throw new LocalizedException(
                new Phrase(
                    'Can\'t migrate the data of table "%1" to table "%2" because "%2" has no column named "%3". '
                    . 'Columns are copied by name, so rename or remove columns in a separate release.',
                    [$oldTableName, $table->getName(), implode('", "', $missingColumnNames)]
                )
            );
        }

        return $columns;
    }
}
