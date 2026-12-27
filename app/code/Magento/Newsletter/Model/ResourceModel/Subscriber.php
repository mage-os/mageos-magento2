<?php
/**
 * Copyright 2011 Adobe
 * All Rights Reserved.
 */
namespace Magento\Newsletter\Model\ResourceModel;

use Magento\Framework\Exception\LocalizedException;
use Magento\Newsletter\Model\Subscriber as SubscriberModel;

/**
 * Newsletter subscriber resource model
 *
 * @api
 * @since 100.0.2
 */
class Subscriber extends \Magento\Customer\Model\ResourceModel\Subscriber
{
    /**
     * Name of subscriber link DB table
     *
     * @var string
     */
    protected $_subscriberLinkTable;

    /**
     * @inheritdoc
     */
    protected function _construct()
    {
        parent::_construct();
        $this->_subscriberLinkTable = $this->getTable('newsletter_queue_link');
    }

    /**
     * Updates data when subscriber received
     *
     * @param SubscriberModel $subscriber
     * @param \Magento\Newsletter\Model\Queue $queue
     * @return $this
     * @throws LocalizedException
     */
    public function received(SubscriberModel $subscriber, \Magento\Newsletter\Model\Queue $queue)
    {
        $this->connection->beginTransaction();
        try {
            $data['letter_sent_at'] = $this->_date->gmtDate();
            $this->connection->update(
                $this->_subscriberLinkTable,
                $data,
                ['subscriber_id = ?' => $subscriber->getId(), 'queue_id = ?' => $queue->getId()]
            );
            $this->connection->commit();
        } catch (\Exception $e) {
            $this->connection->rollBack();
            throw new LocalizedException(__('We cannot mark as received subscriber.'));
        }
        return $this;
    }
}
