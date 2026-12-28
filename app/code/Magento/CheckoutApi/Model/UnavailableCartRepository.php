<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CheckoutApi\Model;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\CartInterface;

/**
 * Prevent cart reads and writes in a deployment without quote storage.
 */
class UnavailableCartRepository implements CartRepositoryInterface
{
    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function get($cartId)
    {
        throw new LocalizedException(__('Shopping carts are unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function getList(SearchCriteriaInterface $searchCriteria)
    {
        throw new LocalizedException(__('Shopping carts are unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function getForCustomer($customerId, array $sharedStoreIds = [])
    {
        throw new LocalizedException(__('Shopping carts are unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function getActive($cartId, array $sharedStoreIds = [])
    {
        throw new LocalizedException(__('Shopping carts are unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function getActiveForCustomer($customerId, array $sharedStoreIds = [])
    {
        throw new LocalizedException(__('Shopping carts are unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function save(CartInterface $quote)
    {
        throw new LocalizedException(__('Shopping carts are unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function delete(CartInterface $quote)
    {
        throw new LocalizedException(__('Shopping carts are unavailable.'));
    }
}
