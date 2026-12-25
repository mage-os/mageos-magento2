<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB\Setup;

use Magento\Framework\Setup\Declaration\Schema\Comparator as MagentoComparator;
use Magento\Framework\Setup\Declaration\Schema\Dto\Column;
use Magento\Framework\Setup\Declaration\Schema\Dto\ElementInterface;
use Magento\Framework\Setup\Declaration\Schema\Dto\Index;
use Magento\Framework\Setup\Declaration\Schema\Dto\Table;
use Morozov\PgCompat\DB\EngineResolver;

/**
 * Compares declared and existing schema elements by their Postgres definition.
 */
class Comparator extends MagentoComparator
{
    /**
     * @param EngineResolver $engineResolver
     * @param ColumnSignature $columnSignature
     */
    public function __construct(
        private readonly EngineResolver $engineResolver,
        private readonly ColumnSignature $columnSignature
    ) {
    }

    /**
     * @inheritdoc
     */
    public function compare(ElementInterface $first, ElementInterface $second)
    {
        if (!$this->engineResolver->isPostgres()) {
            return parent::compare($first, $second);
        }
        if ($first instanceof Column && $second instanceof Column) {
            return $this->columnSignature->of($first) === $this->columnSignature->of($second);
        }
        if ($first instanceof Table && $second instanceof Table) {
            // Engine, charset, collation and comment are MySQL table options.
            return $first->getResource() === $second->getResource();
        }
        if ($first instanceof Index && $second instanceof Index) {
            return $first->getColumnNames() === $second->getColumnNames();
        }
        return parent::compare($first, $second);
    }
}
