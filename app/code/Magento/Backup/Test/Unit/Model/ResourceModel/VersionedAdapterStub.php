<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backup\Test\Unit\Model\ResourceModel;

use Magento\Framework\DB\Adapter\AdapterInterface;

/**
 * Adapter that is not Pdo\Mysql but reports a server version (e.g. a Postgres adapter).
 */
interface VersionedAdapterStub extends AdapterInterface
{
    /**
     * @return string|null
     */
    public function getServerVersion();

    /**
     * @return array
     */
    public function getConfig();
}
