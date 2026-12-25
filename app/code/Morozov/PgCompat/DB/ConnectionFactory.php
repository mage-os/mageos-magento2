<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB;

use Magento\Framework\App\ResourceConnection\ConnectionFactory as MagentoConnectionFactory;
use Magento\Framework\DB\Adapter\DdlCache;

/**
 * Opens Postgres connections and leaves every other one to Magento.
 *
 * The preference for ConnectionAdapterInterface is deliberately not taken over: on MySQL it may already
 * point to another module's adapter (or to the one of the integration test framework).
 */
class ConnectionFactory extends MagentoConnectionFactory
{
    /**
     * @inheritdoc
     */
    public function create(array $connectionConfig)
    {
        if (!DbEngine::isPostgres($connectionConfig)) {
            return parent::create(DbEngine::mysqlAdapterConfig($connectionConfig));
        }
        $connection = $this->objectManager->create(Postgres::class, ['config' => $connectionConfig])->getConnection();
        $connection->setCacheAdapter($this->objectManager->get(DdlCache::class));
        return $connection;
    }
}
