<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Customer\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Newsletter\Model\Subscriber;
use Magento\Newsletter\Model\SubscriptionManagerInterface;

/**
 * Reject subscription changes when the newsletter module is unavailable.
 */
class DisabledNewsletterSubscriptions implements SubscriptionManagerInterface
{
    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function subscribe(string $email, int $storeId): Subscriber
    {
        throw new LocalizedException(__('Newsletter subscriptions are unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function unsubscribe(string $email, int $storeId, string $confirmCode): Subscriber
    {
        throw new LocalizedException(__('Newsletter subscriptions are unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function subscribeCustomer(int $customerId, int $storeId): Subscriber
    {
        throw new LocalizedException(__('Newsletter subscriptions are unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function unsubscribeCustomer(int $customerId, int $storeId): Subscriber
    {
        throw new LocalizedException(__('Newsletter subscriptions are unavailable.'));
    }
}
