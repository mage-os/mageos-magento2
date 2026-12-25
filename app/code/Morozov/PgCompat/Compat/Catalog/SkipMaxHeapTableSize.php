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
    public function __construct(private readonly EngineResolver $engineResolver)
    {
    }

    public function aroundSet(MaxHeapTableSizeProcessor $subject, callable $proceed, $maxHeapTableSize = null): void
    {
        if (!$this->engineResolver->isPostgres()) {
            $proceed($maxHeapTableSize);
        }
    }

    public function aroundRestore(MaxHeapTableSizeProcessor $subject, callable $proceed): void
    {
        if (!$this->engineResolver->isPostgres()) {
            $proceed();
        }
    }
}
