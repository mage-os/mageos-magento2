<?php
/**
 * Copyright 2017 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\MessageQueue\Test\Unit;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\NotFoundException;
use Magento\Framework\MessageQueue\CallbackInvoker;
use Magento\Framework\MessageQueue\ConnectionLostException;
use Magento\Framework\MessageQueue\Consumer;
use Magento\Framework\MessageQueue\Consumer\ConfigInterface;
use Magento\Framework\MessageQueue\ConsumerConfigurationInterface;
use Magento\Framework\MessageQueue\EnvelopeInterface;
use Magento\Framework\MessageQueue\LockInterface;
use Magento\Framework\MessageQueue\MessageController;
use Magento\Framework\MessageQueue\MessageEncoder;
use Magento\Framework\MessageQueue\MessageStateResetter;
use Magento\Framework\MessageQueue\PoisonPill\PoisonPillCompareInterface;
use Magento\Framework\MessageQueue\PoisonPill\PoisonPillReadInterface;
use Magento\Framework\MessageQueue\QueueInterface;
use Magento\Framework\MessageQueue\QueueRepository;
use Magento\Framework\Phrase;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Unit test for Consumer class.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ConsumerTest extends TestCase
{
    /**
     * @var ConsumerConfigurationInterface|MockObject
     */
    private $configuration;

    /**
     * @var MessageEncoder|MockObject
     */
    private $messageEncoder;

    /**
     * @var QueueRepository|MockObject
     */
    private $queueRepository;

    /**
     * @var \Magento\Framework\MessageQueue\CallbackInvoker
     */
    private $callbackInvoker;

    /**
     * @var ConfigInterface|MockObject
     */
    private $consumerConfig;

    /**
     * @var MessageController|MockObject
     */
    private $messageController;

    /**
     * @var ResourceConnection|MockObject
     */
    private $resource;

    /**
     * @var LoggerInterface|MockObject
     */
    private $logger;

    /**
     * @var \Magento\Framework\Communication\ConfigInterface|MockObject
     */
    private $communicationConfig;

    /**
     * @var Consumer
     */
    private $consumer;

    /**
     * @var PoisonPillReadInterface|MockObject
     */
    private $poisonPillRead;

    /**
     * @var PoisonPillCompareInterface|MockObject
     */
    private $poisonPillCompare;

    /**
     * @var DeploymentConfig|MockObject
     */
    private $deploymentConfig;

    /**
     * Set up.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->configuration = $this
            ->getMockBuilder(ConsumerConfigurationInterface::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->messageEncoder = $this->getMockBuilder(MessageEncoder::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->queueRepository = $this->getMockBuilder(QueueRepository::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->resource = $this->getMockBuilder(ResourceConnection::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->deploymentConfig = $this->createMock(DeploymentConfig::class);

        $objectManager = new ObjectManager($this);
        $this->poisonPillCompare = $this->createMock(PoisonPillCompareInterface::class);
        $this->poisonPillRead = $this->createMock(PoisonPillReadInterface::class);
        //Hard dependency used because CallbackInvoker invokes closure logic defined inside of Customer class.
        $this->callbackInvoker = new CallbackInvoker(
            $this->poisonPillRead,
            $this->poisonPillCompare,
            $this->deploymentConfig
        );
        $this->consumer = $objectManager->getObject(
            Consumer::class,
            [
                'invoker' => $this->callbackInvoker,
                'messageEncoder' => $this->messageEncoder,
                'resource' => $this->resource,
                'configuration' => $this->configuration,
                'logger' => $this->logger,
                'queueRepository' => $this->queueRepository
            ]
        );

        $this->consumerConfig = $this->createMock(ConfigInterface::class);
        $objectManager->setBackwardCompatibleProperty(
            $this->consumer,
            'consumerConfig',
            $this->consumerConfig
        );
        $this->messageController = $this->getMockBuilder(MessageController::class)
            ->disableOriginalConstructor()
            ->getMock();
        $objectManager->setBackwardCompatibleProperty(
            $this->consumer,
            'messageController',
            $this->messageController
        );
        $this->communicationConfig = $this
            ->createMock(\Magento\Framework\Communication\ConfigInterface::class);
        $objectManager->setBackwardCompatibleProperty(
            $this->consumer,
            'communicationConfig',
            $this->communicationConfig
        );
    }

    /**
     * Test for process method with NotFoundException.
     *
     * @return void
     */
    public function testProcessWithNotFoundException()
    {
        $properties = ['topic_name' => 'topic.name'];
        $topicConfig = ['is_synchronous' => true];
        $numberOfMessages = 1;
        $consumerName = 'consumer.name';
        $exceptionPhrase = new Phrase('Exception successfully thrown');
        $this->poisonPillRead->expects($this->atLeastOnce())->method('getLatestVersion')->willReturn('version-1');
        $this->poisonPillCompare->expects($this->atLeastOnce())->method('isLatestVersion')->willReturn(true);
        $this->deploymentConfig->expects($this->any())->method('get')
            ->with('queue/consumers_wait_for_messages', 1)->willReturn(1);
        $queue = $this->createMock(QueueInterface::class);
        $this->configuration->expects($this->once())->method('getQueue')->willReturn($queue);
        $envelope = $this->createMock(EnvelopeInterface::class);
        $queue->expects($this->atLeastOnce())->method('dequeue')->willReturn($envelope);
        $envelope->expects($this->once())->method('getProperties')->willReturn($properties);
        $this->communicationConfig->expects($this->once())->method('getTopic')->with($properties['topic_name'])
            ->willReturn($topicConfig);
        $this->configuration->expects($this->atLeastOnce())->method('getConsumerName')->willReturn($consumerName);
        $this->messageController->expects($this->once())->method('lock')->with($envelope, $consumerName)
            ->willThrowException(
                new NotFoundException(
                    $exceptionPhrase
                )
            );
        $queue->expects($this->once())->method('acknowledge')->with($envelope);
        $this->logger->expects($this->once())->method('warning')->with($exceptionPhrase->render());

        $this->consumer->process($numberOfMessages);
    }

    /**
     * A message whose handler throws an exception or a PHP error is rejected and its lock is released.
     *
     * @param Throwable $failure
     * @return void
     */
    #[DataProvider('handlerFailureDataProvider')]
    public function testProcessRejectsMessageWhenHandlerFails(Throwable $failure): void
    {
        $topicName = 'topic.name';
        $consumerName = 'consumer.name';
        $this->poisonPillRead->method('getLatestVersion')->willReturn('version-1');
        $this->poisonPillCompare->method('isLatestVersion')->willReturn(true);
        $queue = $this->createMock(QueueInterface::class);
        $this->configuration->method('getQueue')->willReturn($queue);
        $this->configuration->method('getConsumerName')->willReturn($consumerName);
        $this->configuration->method('getTopicNames')->willReturn([$topicName]);
        $this->configuration->method('getHandlers')->with($topicName)->willReturn([
            static function () use ($failure): void {
                throw $failure;
            }
        ]);
        $this->communicationConfig->method('getTopic')->with($topicName)->willReturn(['is_synchronous' => false]);
        $this->messageEncoder->method('decode')->willReturn('bad');
        $envelope = $this->createStub(EnvelopeInterface::class);
        $envelope->method('getProperties')->willReturn(['topic_name' => $topicName]);
        $envelope->method('getBody')->willReturn('"bad"');
        $queue->expects($this->once())->method('dequeue')->willReturn($envelope);
        $lock = $this->createStub(LockInterface::class);
        $lock->method('getId')->willReturn(7);
        $this->messageController->expects($this->once())->method('lock')->with($envelope, $consumerName)
            ->willReturn($lock);
        $connection = $this->createMock(AdapterInterface::class);
        $this->resource->method('getConnection')->willReturn($connection);
        $this->resource->method('getTableName')->with('queue_lock')->willReturn('queue_lock');

        $queue->expects($this->once())->method('reject')->with($envelope, false, $failure->getMessage());
        $queue->expects($this->never())->method('acknowledge');
        $connection->expects($this->once())->method('delete')->with('queue_lock', ['id = ?' => 7]);
        $connection->expects($this->never())->method('rollBack');

        $this->consumer->process(1);
    }

    /**
     * The transaction a failed handler left open ends before the queue stores the status of the message.
     *
     * @return void
     */
    public function testProcessRollsBackTransactionLeftOpenByHandler(): void
    {
        $level = 0;
        $calls = [];
        $queue = $this->prepareFailingHandler(static function () use (&$level): void {
            $level = 2;
            throw new \TypeError('Handler threw a TypeError');
        });
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('getTransactionLevel')->willReturnCallback(static function () use (&$level): int {
            return $level;
        });
        $connection->method('rollBack')->willReturnCallback(static function () use (&$level, &$calls): void {
            $level--;
            $calls[] = 'rollBack';
        });
        $this->resource->method('getConnection')->willReturn($connection);
        $this->resource->expects($this->never())->method('closeConnection');
        $queue->method('reject')->willReturnCallback(static function () use (&$calls): void {
            $calls[] = 'reject';
        });

        $this->consumer->process(1);

        $this->assertSame(['rollBack', 'rollBack', 'reject'], $calls);
    }

    /**
     * A transaction that was open before the message arrived belongs to the caller.
     *
     * @return void
     */
    public function testProcessKeepsTransactionOfCaller(): void
    {
        $this->prepareFailingHandler(static function (): void {
            throw new \TypeError('Handler threw a TypeError');
        })->expects($this->once())->method('reject');
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('getTransactionLevel')->willReturn(1);
        $connection->expects($this->never())->method('rollBack');
        $this->resource->method('getConnection')->willReturn($connection);

        $this->consumer->process(1);
    }

    /**
     * A lost connection can't be rolled back. The message is still handled as before.
     *
     * @return void
     */
    public function testProcessDropsConnectionWhenRollBackFails(): void
    {
        $level = 0;
        $queue = $this->prepareFailingHandler(static function () use (&$level): void {
            $level = 1;
            throw new ConnectionLostException('Connection lost');
        });
        $queue->expects($this->never())->method('reject');
        $queue->expects($this->never())->method('acknowledge');
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('getTransactionLevel')->willReturnCallback(static function () use (&$level): int {
            return $level;
        });
        $connection->method('rollBack')->willThrowException(new \PDOException('MySQL server has gone away'));
        $this->resource->method('getConnection')->willReturn($connection);
        $this->resource->expects($this->once())->method('closeConnection');
        $this->logger->expects($this->once())->method('error')->with('MySQL server has gone away');

        $this->consumer->process(1);
    }

    /**
     * Prepare one message for an asynchronous topic with the given handler.
     *
     * @param \Closure $handler
     * @return QueueInterface&MockObject
     */
    private function prepareFailingHandler(\Closure $handler): QueueInterface&MockObject
    {
        $topicName = 'topic.name';
        $this->poisonPillRead->method('getLatestVersion')->willReturn('version-1');
        $this->poisonPillCompare->method('isLatestVersion')->willReturn(true);
        $queue = $this->createMock(QueueInterface::class);
        $this->configuration->method('getQueue')->willReturn($queue);
        $this->configuration->method('getConsumerName')->willReturn('consumer.name');
        $this->configuration->method('getTopicNames')->willReturn([$topicName]);
        $this->configuration->method('getHandlers')->willReturn([$handler]);
        $this->communicationConfig->method('getTopic')->willReturn(['is_synchronous' => false]);
        $this->messageEncoder->method('decode')->willReturn('bad');
        $envelope = $this->createStub(EnvelopeInterface::class);
        $envelope->method('getProperties')->willReturn(['topic_name' => $topicName]);
        $envelope->method('getBody')->willReturn('"bad"');
        $queue->method('dequeue')->willReturn($envelope);
        return $queue;
    }

    /**
     * @return array
     */
    public static function handlerFailureDataProvider(): array
    {
        return [
            'exception' => [new \RuntimeException('Handler threw an exception')],
            'error' => [new \TypeError('Handler threw a TypeError')],
        ];
    }

    /**
     * Test for process method with 'getMaxIdleTime' and 'getSleep' consumer configurations
     *
     * @return void
     */
    public function testProcessWithGetMaxIdleTimeAndGetSleepConsumerConfigurations()
    {
        $numberOfMessages = 1;
        $this->poisonPillRead->expects($this->atLeastOnce())->method('getLatestVersion')->willReturn('version-1');
        $this->poisonPillCompare->expects($this->any())->method('isLatestVersion')->willReturn(true);
        $this->deploymentConfig->expects($this->any())->method('get')
            ->with('queue/consumers_wait_for_messages', 1)->willReturn(1);
        $queue = $this->getMockBuilder(\Magento\Framework\MessageQueue\QueueInterface::class)
            ->disableOriginalConstructor()->getMock();
        $this->configuration->expects($this->once())->method('getQueue')->willReturn($queue);
        $queue->expects($this->atMost(2))->method('dequeue')->willReturn(null);
        $this->configuration->expects($this->once())->method('getMaxIdleTime')->willReturn('2');
        $this->configuration->expects($this->once())->method('getSleep')->willReturn('2');
        $this->consumer->process($numberOfMessages);
    }

    public function testProcessResetsStateAfterEachInvokedMessage(): void
    {
        $messageStateResetter = $this->mockMessageStateResetter();
        $this->poisonPillRead->method('getLatestVersion')->willReturn('version-1');
        $this->poisonPillCompare->method('isLatestVersion')->willReturn(true);
        $this->deploymentConfig->method('get')->willReturn(1);
        $queue = $this->createMock(QueueInterface::class);
        $this->configuration->method('getQueue')->willReturn($queue);
        $this->configuration->method('getConsumerName')->willReturn('consumer.name');
        $envelope = $this->createStub(EnvelopeInterface::class);
        $envelope->method('getProperties')->willReturn(['topic_name' => 'topic.name']);
        $queue->expects($this->exactly(2))->method('dequeue')->willReturn($envelope);
        $this->communicationConfig->method('getTopic')->willReturn(['is_synchronous' => true]);
        $this->messageController->method('lock')
            ->willThrowException(new NotFoundException(new Phrase('Not found')));

        $messageStateResetter->expects($this->exactly(2))->method('resetState')->with($this->configuration);

        $this->consumer->process(2);
    }

    public function testProcessResetsStateAfterSubscribedMessageEvenWhenCallbackFails(): void
    {
        $messageStateResetter = $this->mockMessageStateResetter();
        $queue = $this->createMock(QueueInterface::class);
        $this->configuration->method('getQueue')->willReturn($queue);
        $envelope = $this->createStub(EnvelopeInterface::class);
        $envelope->method('getProperties')->willThrowException(new \Error('Broken message'));
        $queue->expects($this->once())->method('subscribe')
            ->willReturnCallback(static function (\Closure $callback) use ($envelope): void {
                $callback($envelope);
            });

        $queue->expects($this->once())->method('reject')->with($envelope, false, 'Broken message')
            ->willThrowException(new \RuntimeException('Queue not available'));

        $messageStateResetter->expects($this->once())->method('resetState')->with($this->configuration);
        $this->expectExceptionObject(new \RuntimeException('Queue not available'));

        $this->consumer->process();
    }

    private function mockMessageStateResetter(): MessageStateResetter&MockObject
    {
        $messageStateResetter = $this->createMock(MessageStateResetter::class);
        (new ObjectManager($this))->setBackwardCompatibleProperty(
            $this->consumer,
            'messageStateResetter',
            $messageStateResetter
        );
        return $messageStateResetter;
    }
}
