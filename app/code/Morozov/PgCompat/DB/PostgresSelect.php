<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB;

use Magento\Framework\DB\Select;
use Morozov\PgCompat\DB\Dialect\SelectAdjuster;

/**
 * A select that is adjusted to the Postgres rules for grouping and sorting when it is turned into SQL.
 *
 * The object itself keeps the parts exactly as core and extensions set them.
 */
class PostgresSelect extends Select
{
    /**
     * @inheritdoc
     */
    public function assemble()
    {
        $adjuster = new SelectAdjuster();
        if ($this->isPlain($adjuster)) {
            return parent::assemble();
        }
        $copy = clone $this;
        $adjuster->adjust($copy);
        return $copy->assembleAsIs();
    }

    /**
     * Without grouping, order and totals there is nothing to adjust.
     *
     * @param SelectAdjuster $adjuster
     * @return bool
     */
    private function isPlain(SelectAdjuster $adjuster): bool
    {
        return !$this->getPart(self::GROUP) && !$this->getPart(self::HAVING) && !$this->getPart(self::ORDER)
            && !$adjuster->isTotal($this);
    }

    /**
     * The SQL to run on its own, not inside another query: rows come in the order of the primary key unless
     * the select sorts them itself. InnoDB usually returns them so, and core and extensions got used to it, while
     * Postgres moves a row to another place each time it is updated.
     *
     * @return string
     */
    public function assembleForResult(): string
    {
        $adjuster = new SelectAdjuster();
        $isPlain = $this->isPlain($adjuster);
        $copy = clone $this;
        $adjuster->sortByPrimaryKey($copy);
        // The key of the first table is all that a plain select gets, and its columns need no adjusting.
        return $isPlain ? $copy->assembleAsIs() : (string) $copy->assemble();
    }

    /**
     * Build the SQL without any change
     *
     * @return string
     */
    private function assembleAsIs(): string
    {
        return (string) parent::assemble();
    }
}
