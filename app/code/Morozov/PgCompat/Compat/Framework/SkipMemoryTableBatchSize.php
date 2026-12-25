<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Compat\Framework;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Indexer\BatchSizeManagement;
use Morozov\PgCompat\DB\Adapter\PostgresAdapterInterface;

/**
 * The batch size check tunes MySQL MEMORY tables, which Postgres does not have.
 */
class SkipMemoryTableBatchSize
{
    /**
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundEnsureBatchSize(
        BatchSizeManagement $subject,
        callable $proceed,
        AdapterInterface $connection,
        $batchSize
    ): void {
        if (!$connection instanceof PostgresAdapterInterface) {
            $proceed($connection, $batchSize);
        }
    }
}
