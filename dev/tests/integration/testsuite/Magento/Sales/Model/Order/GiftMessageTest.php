<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Sales\Model\Order;

use Magento\Framework\DataObject;
use Magento\GiftMessage\Helper\Message;
use Magento\GiftMessage\Model\MessageFactory;
use Magento\GiftMessage\Model\ResourceModel\Message as MessageResource;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Verify the same message can be retrieved from an order after persistence.
 */
class GiftMessageTest extends TestCase
{
    #[DbIsolation(true)]
    public function testReadPersistedMessage(): void
    {
        $manager = Bootstrap::getObjectManager();
        $message = $manager->get(MessageFactory::class)->create();
        $message->setSender('Sender')->setRecipient('Recipient')->setMessage('A <gift>');
        $manager->get(MessageResource::class)->save($message);

        $order = new DataObject(['gift_message_id' => $message->getId()]);
        $helper = $manager->get(Message::class);
        self::assertTrue($helper->isEnabled());
        self::assertSame('A &lt;gift&gt;', $helper->getEscapedGiftMessage($order));
        self::assertSame('Sender', $helper->getGiftMessageForEntity($order)->getSender());
    }
}
