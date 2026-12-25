<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Compat\Catalog;

use Magento\Catalog\Model\ResourceModel\MaxHeapTableSizeProcessor;
use Morozov\PgCompat\DB\EngineResolver;

/**
 * max_heap_table_size is a MySQL session variable with no Postgres equivalent.
 *
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 */
class SkipMaxHeapTableSize
{
    /**
     * @param EngineResolver $engineResolver
     */
    public function __construct(private readonly EngineResolver $engineResolver)
    {
    }

    /**
     * Skip the MySQL session variable
     *
     * @param MaxHeapTableSizeProcessor $subject
     * @param callable $proceed
     * @param mixed $maxHeapTableSize
     * @return void
     */
    public function aroundSet(MaxHeapTableSizeProcessor $subject, callable $proceed, $maxHeapTableSize = null): void
    {
        if (!$this->engineResolver->isPostgres()) {
            $proceed($maxHeapTableSize);
        }
    }

    /**
     * Skip the MySQL session variable
     *
     * @param MaxHeapTableSizeProcessor $subject
     * @param callable $proceed
     * @return void
     */
    public function aroundRestore(MaxHeapTableSizeProcessor $subject, callable $proceed): void
    {
        if (!$this->engineResolver->isPostgres()) {
            $proceed();
        }
    }
}
