<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Mview\Test\Unit;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Ddl\Trigger;
use Magento\Framework\DB\Select;
use Magento\Framework\Mview\TriggerCleaner;
use Magento\Framework\Mview\View;
use Magento\Framework\Mview\View\CollectionFactory;
use Magento\Framework\Mview\View\CollectionInterface;
use Magento\Framework\Mview\View\StateInterface;
use Magento\Framework\Mview\View\Subscription;
use Magento\Framework\Mview\ViewFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TriggerCleanerComparisonTest extends TestCase
{
    /**
     * @param array $statements
     * @param string|null $storedStatement
     * @param bool $rebuild
     * @param string $definer
     * @param bool $applyRebuild
     * @return void
     */
    #[DataProvider('statementProvider')]
    public function testSharedTriggerComparedOncePerInvocation(
        array $statements,
        ?string $storedStatement,
        bool $rebuild,
        string $definer = 'shop@localhost',
        bool $applyRebuild = false
    ): void {
        $resource = $this->createMock(ResourceConnection::class);
        $connection = $this->createMock(AdapterInterface::class);
        $select = $this->createMock(Select::class);
        $select->expects(self::exactly(2))->method('from')->with(
            ['information_schema.TRIGGERS'],
            ['TRIGGER_NAME', 'ACTION_STATEMENT', 'EVENT_OBJECT_TABLE', 'DEFINER']
        )->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection->method('select')->willReturn($select);
        $connection->expects(self::exactly(2))->method('fetchOne')
            ->with('SELECT CURRENT_USER()')->willReturn('shop@localhost');
        $storedTriggers = $storedStatement === null ? [] : [
            'trg_prefixed_entity_after_insert' => [
                'TRIGGER_NAME' => 'trg_prefixed_entity_after_insert',
                'ACTION_STATEMENT' => $storedStatement,
                'EVENT_OBJECT_TABLE' => 'prefixed_entity',
                'DEFINER' => $definer,
            ],
        ];
        $updatedTriggers = $storedTriggers;
        if ($applyRebuild) {
            $updatedTriggers['trg_prefixed_entity_after_insert']['ACTION_STATEMENT'] =
                "BEGIN\n" . implode("\n", $statements) . "\nEND";
            $updatedTriggers['trg_prefixed_entity_after_insert']['DEFINER'] = 'shop@localhost';
        }
        $connection->expects(self::exactly(2))->method('fetchAssoc')
            ->willReturnOnConsecutiveCalls($storedTriggers, $updatedTriggers);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getSchemaName')->willReturn('shop');

        $views = [];
        foreach ([array_merge($statements, ['SET @first_only = 1;']), $statements] as $position => $viewStatements) {
            $trigger = new Trigger();
            $trigger->setName('trg_prefixed_entity_after_insert');
            foreach ($viewStatements as $statement) {
                $trigger->addStatement($statement);
            }
            $subscription = $this->createMock(Subscription::class);
            $subscription->expects(self::exactly(2))->method('create')->with(false)->willReturnSelf();
            $subscription->method('getTriggers')->willReturn([$trigger]);
            $saveCount = $position === 1 && $rebuild ? ($applyRebuild ? 1 : 2) : 0;
            $subscription->expects(self::exactly($saveCount))
                ->method('saveTrigger')->with($trigger);
            $view = $this->createMock(View::class);
            $view->method('getSubscriptions')->willReturn([['name' => 'entity']]);
            $view->method('initSubscriptionInstance')->willReturn($subscription);
            $views[] = $view;
        }

        $collection = $this->createMock(CollectionInterface::class);
        $collection->method('getViewsByStateMode')->with(StateInterface::MODE_ENABLED)->willReturn($views);
        $collectionFactory = $this->createMock(CollectionFactory::class);
        $collectionFactory->method('create')->willReturn($collection);
        $viewFactory = $this->createMock(ViewFactory::class);
        $viewFactory->expects(self::never())->method('create');
        $cleaner = new TriggerCleaner($collectionFactory, $resource, $viewFactory);

        $cleaner->removeTriggers();
        $cleaner->removeTriggers();
    }

    /**
     * @return array
     */
    public static function statementProvider(): array
    {
        $first = 'INSERT INTO `prefix_first_cl` (`entity_id`) VALUES (NEW.`entity_id`);';
        $second = 'INSERT INTO `prefix_second_cl` (`entity_id`) VALUES (NEW.`entity_id`);';
        $set = 'SET @entity_id = NEW.`entity_id`;' . PHP_EOL . $first;

        return [
            'missing trigger' => [[$first, $second], null, true],
            'shared unchanged' => [[$first, $second], "BEGIN\n$first\n$second\nEND", false],
            'shared stale' => [[$first, $second], "BEGIN\n$first\n$second\nobsolete;\nEND", true],
            'set unchanged' => [[$set, $second], "BEGIN\n$set\n$second\nEND", false],
            'set changed' => [[$set, $second], "BEGIN\n$first\n$second\nEND", true],
            'internal formatting changed' => [[$first, $second], "BEGIN\n$first  \n\t$second\nEND;", true],
            'formatting rebuilt only on first upgrade' => [
                [$first, $second], "BEGIN\n$first  \n\t$second\nEND", true, 'shop@localhost', true,
            ],
            'definer repaired only on first upgrade' => [
                [$first, $second], "BEGIN\n$first\n$second\nEND", true, 'old@host', true,
            ],
            'outer whitespace unchanged' => [[$first, $second], "  BEGIN\n$first\n$second\nEND;  ", false],
            'changed line endings' => [[$first, $second], "BEGIN\n$first\r\n$second\nEND", true],
            'compound statement unchanged' => [
                ["BEGIN\n$first\nEND;"],
                "BEGIN\nBEGIN\n$first\nEND;\nEND",
                false,
            ],
            'line comment changed' => [
                ["SET @a = 1; -- comment\nSET @b = 2;"],
                "BEGIN\nSET @a = 1; -- comment SET @b = 2;\nEND",
                true,
            ],
            'long literal changed' => [
                ["SET @label = '" . str_repeat('a', 100000) . "b';"],
                "BEGIN\nSET @label = '" . str_repeat('a', 100000) . "c';\nEND",
                true,
            ],
            'long literal unchanged' => [
                ["SET @label = '" . str_repeat('a', 100000) . "';"],
                "BEGIN\nSET @label = '" . str_repeat('a', 100000) . "';\nEND",
                false,
            ],
            'different definer' => [[$first, $second], "BEGIN\n$first\n$second\nEND", true, 'old@host'],
            'different definer host' => [
                [$first, $second], "BEGIN\n$first\n$second\nEND", true, 'shop@%',
            ],
            'literal whitespace changed' => [
                ["SET @label = 'two  spaces';", $second],
                "BEGIN SET @label = 'two spaces'; $second END",
                true,
            ],
            'quoted identifier changed' => [
                ['SET @label = NEW.`two  spaces`;', $second],
                "BEGIN SET @label = NEW.`two spaces`; $second END",
                true,
            ],
            'literal semicolon changed' => [
                ["SET @label = 'a ; b';", $second],
                "BEGIN SET @label = 'a;b'; $second END",
                true,
            ],
        ];
    }
}
