<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Compat\ImportExport;

use Magento\ImportExport\Model\ResourceModel\Helper;
use Morozov\PgCompat\DB\EngineResolver;

/**
 * Postgres has no max_allowed_packet, so use the size Magento falls back to.
 */
class MaxDataSize
{
    /**
     * @param EngineResolver $engineResolver
     */
    public function __construct(private readonly EngineResolver $engineResolver)
    {
    }

    /**
     * Use the default size, because Postgres has no max_allowed_packet
     *
     * @param Helper $subject
     * @param callable $proceed
     * @return mixed
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundGetMaxDataSize(Helper $subject, callable $proceed)
    {
        return $this->engineResolver->isPostgres()
            ? floor(Helper::DB_MAX_PACKET_SIZE * Helper::DB_MAX_PACKET_COEFFICIENT)
            : $proceed();
    }
}
