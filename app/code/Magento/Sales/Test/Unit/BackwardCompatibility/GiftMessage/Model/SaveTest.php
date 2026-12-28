<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Test\Unit\BackwardCompatibility\GiftMessage\Model;

use Magento\Backend\Model\Session\Quote;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\GiftMessage\Helper\Message;
use Magento\GiftMessage\Model\Message as GiftMessage;
use Magento\GiftMessage\Model\MessageFactory;
use Magento\GiftMessage\Model\Save;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SaveTest extends TestCase
{
    /**
     * @var MockObject
     */
    protected $messageFactoryMock;

    /**
     * @var Save
     */
    protected $model;

    /**
     * @var Message&MockObject
     */
    private Message $helper;

    protected function setUp(): void
    {
        $productRepositoryMock = $this->createMock(ProductRepositoryInterface::class);
        $this->messageFactoryMock = $this->getMockBuilder(MessageFactory::class)
            ->onlyMethods(['create'])
            ->disableOriginalConstructor()
            ->getMock();
        $sessionMock = $this->createMock(Quote::class);
        $this->helper = $this->createMock(Message::class);
        $this->model = new Save(
            $productRepositoryMock,
            $this->messageFactoryMock,
            $sessionMock,
            $this->helper
        );
    }

    /**
     * @return void
     */
    public function testDisabledEditorCannotPersistPostedMessages(): void
    {
        $this->helper->method('isEnabled')->willReturn(false);
        $this->messageFactoryMock->expects($this->never())->method('create');
        $this->model->setGiftmessages([1 => ['type' => 'order', 'message' => 'New message']]);

        $this->expectException(\Magento\Framework\Exception\LocalizedException::class);
        $this->model->saveAllInOrder();
    }

    public function testSaveAllInOrder()
    {
        $this->helper->method('isEnabled')->willReturn(true);
        $message = [1 => [
            'from' => 'John Doe',
            'to' => 'Jane Doe',
            'message' => 'I love Magento',
            'type' => 'order'
        ]
        ];
        $this->model->setGiftmessages($message);

        $messageMock = $this->createMock(GiftMessage::class);
        $entityModelMock = $this->createMock(Order::class);

        $this->messageFactoryMock->expects($this->once())->method('create')->willReturn($messageMock);
        $messageMock->expects($this->once())->method('getEntityModelByType')->with('order')->willReturnSelf();
        $messageMock->expects($this->once())->method('load')->with(1)->willReturn($entityModelMock);
        $messageMock->expects($this->atLeastOnce())->method('isMessageEmpty')->willReturn(false);
        $messageMock->expects($this->once())->method('save');
        $entityModelMock->expects($this->once())->method('save');
        $this->assertEquals($this->model, $this->model->saveAllInOrder());
    }
}
