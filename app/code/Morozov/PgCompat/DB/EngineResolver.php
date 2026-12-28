<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB;

use Magento\Framework\App\DeploymentConfig;

class EngineResolver
{
    /**
     * @param DeploymentConfig $deploymentConfig
     */
    public function __construct(private readonly DeploymentConfig $deploymentConfig)
    {
    }

    /**
     * Check whether the store uses Postgres
     *
     * @return bool
     */
    public function isPostgres(): bool
    {
        $default = $this->deploymentConfig->get('db/connection/default');
        return is_array($default) && DbEngine::isPostgres($default);
    }
}
