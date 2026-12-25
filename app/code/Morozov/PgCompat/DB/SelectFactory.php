<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB;

use Magento\Framework\DB\Adapter\AdapterInterface;

/**
 * Creates the selects of Postgres connections.
 */
class SelectFactory extends \Magento\Framework\DB\SelectFactory
{
    /**
     * @inheritdoc
     */
    public function create(AdapterInterface $adapter)
    {
        return new PostgresSelect($adapter, $this->selectRenderer, $this->parts);
    }
}
