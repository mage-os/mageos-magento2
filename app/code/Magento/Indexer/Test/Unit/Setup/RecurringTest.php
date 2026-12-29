<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Indexer\Test\Unit\Setup;

use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Indexer\ConfigInterface;
use Magento\Framework\Indexer\IndexerInterface;
use Magento\Framework\Indexer\IndexerInterfaceFactory;
use Magento\Framework\Json\EncoderInterface;
use Magento\Framework\Mview\TriggerCleaner;
use Magento\Framework\Mview\View;
use Magento\Framework\Mview\View\ChangelogInterface;
use Magento\Framework\Mview\View\StateInterface;
use Magento\Framework\Setup\ModuleContextInterface;
use Magento\Framework\Setup\SchemaSetupInterface;
use Magento\Indexer\Model\Indexer\State;
use Magento\Indexer\Model\Indexer\StateFactory;
use Magento\Indexer\Model\ResourceModel\Indexer\State\Collection;
use Magento\Indexer\Model\ResourceModel\Indexer\State\CollectionFactory;
use Magento\Indexer\Setup\Recurring;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RecurringTest extends TestCase
{
    /**
     * @param bool $scheduled
     * @param string $status
     * @return void
     */
    #[DataProvider('viewStatusProvider')]
    public function testInstallPreservesChangelogAndRecoversView(bool $scheduled, string $status): void
    {
        $config = $this->createMock(ConfigInterface::class);
        $config->method('getIndexers')->willReturn(['test' => ['indexer_id' => 'test']]);
        $state = $this->createPartialMock(State::class, ['loadByIndexer', 'save']);
        $state->setData(['state_id' => 1, 'indexer_id' => 'test', 'hash_config' => 'hash']);
        $state->expects(self::never())->method('save');
        $stateFactory = $this->createMock(StateFactory::class);
        $stateFactory->method('create')->willReturn($state);
        $states = $this->createMock(Collection::class);
        $states->method('getItems')->willReturn([$state]);
        $statesFactory = $this->createMock(CollectionFactory::class);
        $statesFactory->method('create')->willReturn($states);
        $encoder = $this->createMock(EncoderInterface::class);
        $encoder->method('encode')->willReturn('config');
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('hash')->willReturn('hash');

        $reset = $scheduled && $status !== StateInterface::STATUS_IDLE;
        $viewState = $this->createMock(StateInterface::class);
        $viewState->method('getStatus')->willReturn($status);
        $viewState->expects($reset ? self::once() : self::never())->method('setStatus')
            ->with(StateInterface::STATUS_IDLE)->willReturnSelf();
        $viewState->expects($reset ? self::once() : self::never())->method('save');
        $changelog = $this->createMock(ChangelogInterface::class);
        $changelog->expects($scheduled ? self::once() : self::never())->method('create');
        $view = $this->createMock(View::class);
        $view->method('getState')->willReturn($viewState);
        $view->method('getChangelog')->willReturn($changelog);
        $view->expects(self::never())->method('subscribe');
        $view->expects(self::never())->method('unsubscribe');
        $indexer = $this->createMock(IndexerInterface::class);
        $indexer->method('load')->with('test')->willReturnSelf();
        $indexer->method('isScheduled')->willReturn($scheduled);
        $indexer->expects($scheduled ? self::once() : self::never())->method('getView')->willReturn($view);
        $indexer->expects(self::never())->method('setScheduled');
        $indexerFactory = $this->createMock(IndexerInterfaceFactory::class);
        $indexerFactory->method('create')->willReturn($indexer);
        $cleaner = $this->createMock(TriggerCleaner::class);
        $cleaner->expects(self::once())->method('removeTriggers')->willReturn(true);

        $recurring = new Recurring(
            $statesFactory,
            $stateFactory,
            $config,
            $encryptor,
            $encoder,
            $indexerFactory,
            $cleaner
        );
        $recurring->install(
            $this->createMock(SchemaSetupInterface::class),
            $this->createMock(ModuleContextInterface::class)
        );
    }

    /**
     * @return array
     */
    public static function viewStatusProvider(): array
    {
        return [
            'working scheduled view' => [true, StateInterface::STATUS_WORKING],
            'suspended scheduled view' => [true, StateInterface::STATUS_SUSPENDED],
            'idle scheduled view' => [true, StateInterface::STATUS_IDLE],
            'update on save view' => [false, StateInterface::STATUS_WORKING],
        ];
    }
}
