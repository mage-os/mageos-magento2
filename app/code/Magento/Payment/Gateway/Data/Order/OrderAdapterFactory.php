<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Payment\Gateway\Data\Order;

/**
 * Keep the legacy factory type available to gateways before an order is placed.
 */
class OrderAdapterFactory extends SalesOrderAdapterInterfaceFactory
{
}
