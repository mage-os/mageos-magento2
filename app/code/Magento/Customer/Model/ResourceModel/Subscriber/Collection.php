<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Customer\Model\ResourceModel\Subscriber;

use Magento\Customer\Model\ResourceModel\Subscriber;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Magento\Newsletter\Model\Subscriber as SubscriberModel;

/**
 * Provide subscriber data to accounts without loading the newsletter queue.
 */
class Collection extends AbstractCollection
{
    /**
     * @inheritdoc
     */
    protected function _construct()
    {
        $this->_init(SubscriberModel::class, Subscriber::class);
    }
}
