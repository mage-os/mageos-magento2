<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Payment\Model;

/**
 * Payment information with an associated order.
 */
interface OrderPaymentInfoInterface extends InfoInterface
{
    /**
     * Get the order used to build the gateway request.
     *
     * @return \Magento\Sales\Model\Order
     */
    public function getOrder();
}
