<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CheckoutApi\Model;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Tax\Api\OrderTaxManagementInterface;

/**
 * Order taxes cannot be read in a shop without an order provider.
 */
class UnavailableOrderTaxes implements OrderTaxManagementInterface, OrderTaxCollectionInterface
{
    /**
     * @inheritdoc
     */
    public function getOrderTaxDetails($orderId)
    {
        throw NoSuchEntityException::singleField('order_id', $orderId);
    }

    /**
     * @inheritdoc
     */
    public function loadByOrder($order)
    {
        return $this->getOrderTaxDetails($order->getId());
    }
}
