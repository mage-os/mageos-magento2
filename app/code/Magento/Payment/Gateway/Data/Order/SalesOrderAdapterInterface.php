<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Payment\Gateway\Data\Order;

use Magento\Payment\Gateway\Data\OrderAdapterInterface;

/**
 * Adapter for a placed order, distinct from the cart adapter.
 */
interface SalesOrderAdapterInterface extends OrderAdapterInterface
{
}
