<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Compat\Setup;

use Magento\Setup\Model\FixtureGenerator\AutoIncrement;
use Morozov\PgCompat\DB\EngineResolver;

/**
 * Postgres identity columns step by one; there is no auto_increment_increment.
 */
class IdentityIncrement
{
    /**
     * @param EngineResolver $engineResolver
     */
    public function __construct(private readonly EngineResolver $engineResolver)
    {
    }

    /**
     * Get 1, because Postgres sequences advance by one
     *
     * @param AutoIncrement $subject
     * @param callable $proceed
     * @return mixed
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundGetIncrement(AutoIncrement $subject, callable $proceed)
    {
        return $this->engineResolver->isPostgres() ? 1 : $proceed();
    }
}
