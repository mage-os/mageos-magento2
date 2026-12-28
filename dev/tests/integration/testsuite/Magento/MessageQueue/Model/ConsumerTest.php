<?php
/**
 * Copyright 2020 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\MessageQueue\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\MessageQueue\Consumer;
use Magento\Framework\MessageQueue\ConsumerConfiguration;
use Magento\Framework\MessageQueue\ConsumerFactory;
use Magento\Framework\MessageQueue\EnvelopeFactory;
use Magento\Framework\MessageQueue\QueueInterface;
use Magento\MysqlMq\Model\QueueManagement;
use Magento\MysqlMq\Model\ResourceModel\Queue;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\ObjectManager;
use PHPUnit\Framework\TestCase;

/**
 * Tests the different cases of consumers running by Consumer processor
 */
class ConsumerTest extends TestCase
{
    /**
     * @var ObjectManager
     */
    private $objectManager;

    /**
     * @var Consumer
     */
    private $model;

    /**
     * @var Queue
     */
    private $queueResource;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->objectManager = ObjectManager::getInstance();
        /** @var ConsumerFactory $factory */
        $factory = $this->objectManager->get(ConsumerFactory::class);
        $this->model = $factory->get('demoConsumerWithConnectionException');
        $this->queueResource = $this->objectManager->get(Queue::class);
    }

    /**
     * Test if after connection exception and retry
     * message doesn't have success status but still has status in progress
     *
     * @return void
     */
    public function testRunWithException(): void
    {
        /** @var EnvelopeFactory $envelopFactory */
        $envelopFactory = $this->objectManager->get(EnvelopeFactory::class);
        $messageBody = '{"name":"test"}';
        $topicName = 'demo.connection.exception';
        $queueName = 'queue-connection-exception';
        $envelope = $envelopFactory->create(['body' => $messageBody, 'properties' => ['topic_name' => $topicName]]);
        /** @var QueueInterface $queue */
        $queue = $this->objectManager->create(
            \Magento\MysqlMq\Model\Driver\Queue::class,
            ['queueName' => $queueName]
        );
        $queue->push($envelope);
        $messages = $this->queueResource->getMessages($queueName, 1);
        $envelope = $envelopFactory->create(['body' => $messageBody, 'properties' => $messages[0]]);
        $this->model->process(1);
        $queue->reject($envelope);
        $this->model->process(1);
        $message = $this->getLastMessage($queueName);
        $this->assertEquals(QueueManagement::MESSAGE_STATUS_IN_PROGRESS, $message['status']);
    }

    /**
     * A PHP error skips the rollback in the handler. The queue and the next message must not share its transaction.
     *
     * @return void
     */
    #[DbIsolation(false)]
    public function testNextMessageIsStoredAfterHandlerLeftTransactionOpen(): void
    {
        $topicName = 'demo.connection.exception';
        $queueName = 'queue-connection-exception';
        $resource = $this->objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $table = $resource->getTableName('flag');
        $calls = 0;
        $handler = static function () use ($connection, $table, &$calls): void {
            $calls++;
            $connection->beginTransaction();
            $connection->insert($table, ['flag_code' => 'consumer_test_' . $calls]);
            if ($calls === 1) {
                throw new \TypeError('Handler threw a TypeError');
            }
            $connection->commit();
        };
        $configuration = $this->objectManager->create(ConsumerConfiguration::class, ['data' => [
            ConsumerConfiguration::CONSUMER_NAME => 'demoConsumerWithConnectionException',
            ConsumerConfiguration::QUEUE_NAME => $queueName,
            ConsumerConfiguration::TOPICS => [$topicName => [
                ConsumerConfiguration::TOPIC_HANDLERS => [$handler],
                ConsumerConfiguration::TOPIC_TYPE => ConsumerConfiguration::TYPE_ASYNC,
            ]],
        ]]);
        $queue = $configuration->getQueue();
        while ($message = $queue->dequeue()) {
            $queue->acknowledge($message);
        }
        foreach (['first', 'second'] as $name) {
            $queue->push($this->objectManager->get(EnvelopeFactory::class)->create(
                ['body' => json_encode(['name' => $name]), 'properties' => [
                    'topic_name' => $topicName,
                    'message_id' => uniqid($name, true),
                ]]
            ));
        }

        try {
            $this->objectManager->create(Consumer::class, ['configuration' => $configuration])->process(2);
            $level = $connection->getTransactionLevel();
        } finally {
            while ($connection->getTransactionLevel() > 0) {
                $connection->rollBack();
            }
            $flags = $connection->fetchCol(
                $connection->select()->from($table, 'flag_code')->where('flag_code LIKE ?', 'consumer_test_%')
            );
            $connection->delete($table, ['flag_code LIKE ?' => 'consumer_test_%']);
        }

        $this->assertSame(2, $calls);
        $this->assertSame(0, $level, 'The transaction of the first message is still open.');
        $this->assertSame(['consumer_test_2'], $flags);
        $this->assertEquals(
            QueueManagement::MESSAGE_STATUS_COMPLETE,
            $this->getLastMessage($queueName)[QueueManagement::MESSAGE_STATUS]
        );
    }

    /**
     * Return last message by queue name
     *
     * @param string $queueName
     * @return array
     */
    private function getLastMessage(string $queueName)
    {
        $connection = $this->queueResource->getConnection();
        $select = $connection->select()
            ->from(
                ['queue_message' => $this->queueResource->getTable('queue_message')],
                []
            )->join(
                ['queue_message_status' => $this->queueResource->getTable('queue_message_status')],
                'queue_message.id = queue_message_status.message_id',
                [
                    QueueManagement::MESSAGE_QUEUE_RELATION_ID => 'id',
                    QueueManagement::MESSAGE_STATUS => 'status',
                ]
            )->join(
                ['queue' => $this->queueResource->getTable('queue')],
                'queue.id = queue_message_status.queue_id',
                [QueueManagement::MESSAGE_QUEUE_NAME => 'name']
            )->where('queue.name = ?', $queueName)
            ->order(['queue_message_status.id DESC']);

        return $connection->fetchRow($select);
    }
}
