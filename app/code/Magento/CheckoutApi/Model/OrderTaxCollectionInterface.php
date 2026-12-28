<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CheckoutApi\Model;

/**
 * Order tax lookup used when displaying tax breakdowns.
 */
interface OrderTaxCollectionInterface
{
    /**
     * Retrieve the tax rows for this order.
     *
     * @param \Magento\Framework\DataObject $order
     * @return \Magento\Framework\Data\Collection
     */
    public function loadByOrder($order);
}
