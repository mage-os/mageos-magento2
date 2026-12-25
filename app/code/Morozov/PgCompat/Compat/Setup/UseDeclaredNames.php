<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Compat\Setup;

use Magento\Framework\Setup\Declaration\Schema\Diff\Diff;
use Magento\Framework\Setup\Declaration\Schema\Diff\TableDiff;
use Magento\Framework\Setup\Declaration\Schema\Dto\ElementInterface;
use Magento\Framework\Setup\Declaration\Schema\Dto\Table;
use Morozov\PgCompat\DB\EngineResolver;
use Morozov\PgCompat\DB\Setup\DeclaredNames;

/**
 * Lets the schema diff match Postgres indexes and constraints with their declaration.
 */
class UseDeclaredNames
{
    public function __construct(
        private readonly EngineResolver $engineResolver,
        private readonly DeclaredNames $declaredNames
    ) {
    }

    /**
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeDiff(
        TableDiff $subject,
        ElementInterface $declaredTable,
        ElementInterface $generatedTable,
        Diff $diff
    ): array {
        if ($declaredTable instanceof Table && $generatedTable instanceof Table && $this->engineResolver->isPostgres()) {
            $generatedTable = $this->declaredNames->apply($declaredTable, $generatedTable);
        }
        return [$declaredTable, $generatedTable, $diff];
    }
}
