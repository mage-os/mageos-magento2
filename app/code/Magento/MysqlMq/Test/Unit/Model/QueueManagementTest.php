<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\MysqlMq\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\MysqlMq\Model\QueueManagement;
use Magento\MysqlMq\Model\ResourceModel\Queue;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit test for QueueManagement model.
 */
class QueueManagementTest extends TestCase
{
    /**
     * @var Queue|MockObject
     */
    private $messageResource;

    /**
     * @var ScopeConfigInterface|MockObject
     */
    private $scopeConfig;

    /**
     * @var DateTime|MockObject
     */
    private $dateTime;

    /**
     * @var QueueManagement
     */
    private $queueManagement;

    /**
     * Set up.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->messageResource = $this->createMock(Queue::class);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->dateTime = $this->createMock(DateTime::class);

        $objectManager = new ObjectManager($this);
        $this->queueManagement = $objectManager->getObject(
            QueueManagement::class,
            [
                'messageResource' => $this->messageResource,
                'scopeConfig' => $this->scopeConfig,
                'dateTime' => $this->dateTime,
            ]
        );
    }

    /**
     * Test for addMessageToQueues method.
     *
     * @return void
     */
    public function testAddMessageToQueues()
    {
        $topicName = 'topic.name';
        $queueNames = ['queue0', 'queue1'];
        $message = 'test_message';
        $messageId = 1;
        $this->messageResource->expects($this->once())
            ->method('saveMessage')->with($topicName, $message)->willReturn($messageId);
        $this->messageResource->expects($this->once())
            ->method('linkQueues')->with($messageId, $queueNames)->willReturnSelf();
        $this->assertEquals(
            $this->queueManagement,
            $this->queueManagement->addMessageToQueues($topicName, $message, $queueNames)
        );
    }

    /**
     * Test for addMessagesToQueues method.
     *
     * @return void
     */
    public function testAddMessagesToQueues()
    {
        $topicName = 'topic.name';
        $queueNames = ['queue0', 'queue1'];
        $messages = ['test_message0', 'test_message1'];
        $messageIds = [1, 2];
        $this->messageResource->expects($this->once())
            ->method('saveMessages')->with($topicName, $messages)->willReturn($messageIds);
        $this->messageResource->expects($this->once())
            ->method('linkMessagesWithQueues')->with($messageIds, $queueNames)->willReturnSelf();
        $this->assertEquals(
            $this->queueManagement,
            $this->queueManagement->addMessagesToQueues($topicName, $messages, $queueNames)
        );
    }

    /**
     * Test for markMessagesForDelete method.
     *
     * @return void
     */
    public function testMarkMessagesForDelete()
    {
        $now = 1486741063;
        $this->mockLifetimes(1, 2, 3, 4);
        $this->dateTime->method('gmtTimestamp')->willReturn($now);
        $this->messageResource->expects($this->exactly(4))->method('getExpiredRelationIds')
            ->willReturnMap([
                [QueueManagement::MESSAGE_STATUS_COMPLETE, $now - 60, ['11', '12']],
                [QueueManagement::MESSAGE_STATUS_ERROR, $now - 120, ['13']],
                [QueueManagement::MESSAGE_STATUS_NEW, $now - 180, ['14']],
                [QueueManagement::MESSAGE_STATUS_IN_PROGRESS, $now - 240, ['99']],
            ]);
        $marked = [];
        $this->messageResource->expects($this->exactly(3))->method('markForDelete')
            ->willReturnCallback(function (array $relationIds, int $status) use (&$marked) {
                $marked[$status] = $relationIds;
            });
        $this->messageResource->expects($this->once())->method('pushBackForRetry')->with('99');
        $this->messageResource->expects($this->once())->method('deleteMarkedMessages');

        $this->queueManagement->markMessagesForDelete();

        $this->assertSame(
            [
                QueueManagement::MESSAGE_STATUS_COMPLETE => ['11', '12'],
                QueueManagement::MESSAGE_STATUS_ERROR => ['13'],
                QueueManagement::MESSAGE_STATUS_NEW => ['14'],
            ],
            $marked
        );
    }

    /**
     * Statuses with lifetime 0 are not cleaned up.
     *
     * @return void
     */
    public function testMarkMessagesForDeleteSkipsStatusesWithoutLifetime()
    {
        $this->mockLifetimes(0, 2, 0, 0);
        $this->dateTime->method('gmtTimestamp')->willReturn(1486741063);
        $this->messageResource->expects($this->once())->method('getExpiredRelationIds')
            ->with(QueueManagement::MESSAGE_STATUS_ERROR, 1486741063 - 120)
            ->willReturn([]);
        $this->messageResource->expects($this->never())->method('pushBackForRetry');
        $this->messageResource->expects($this->once())->method('deleteMarkedMessages');

        $this->queueManagement->markMessagesForDelete();
    }

    /**
     * Configure message lifetimes in minutes.
     *
     * @param int $complete
     * @param int $error
     * @param int $new
     * @param int $inProgress
     * @return void
     */
    private function mockLifetimes(int $complete, int $error, int $new, int $inProgress): void
    {
        $this->scopeConfig->method('getValue')->willReturnMap([
            [QueueManagement::XML_PATH_SUCCESSFUL_MESSAGES_LIFETIME, ScopeInterface::SCOPE_STORE, null, $complete],
            [QueueManagement::XML_PATH_FAILED_MESSAGES_LIFETIME, ScopeInterface::SCOPE_STORE, null, $error],
            [QueueManagement::XML_PATH_NEW_MESSAGES_LIFETIME, ScopeInterface::SCOPE_STORE, null, $new],
            [QueueManagement::XML_PATH_RETRY_IN_PROGRESS_AFTER, ScopeInterface::SCOPE_STORE, null, $inProgress],
        ]);
    }

    /**
     * Test for changeStatus method.
     */
    public function testChangeStatus()
    {
        $messageIds = [1, 2];
        $status = QueueManagement::MESSAGE_STATUS_TO_BE_DELETED;
        $this->messageResource->expects($this->once())->method('changeStatus')->with($messageIds, $status);
        $this->queueManagement->changeStatus($messageIds, $status);
    }
}
