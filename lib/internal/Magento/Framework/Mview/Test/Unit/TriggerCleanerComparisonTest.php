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
     * @return void
     */
    #[DataProvider('statementProvider')]
    public function testSharedTriggerComparedOncePerInvocation(
        array $statements,
        ?string $storedStatement,
        bool $rebuild
    ): void {
        $resource = $this->createMock(ResourceConnection::class);
        $connection = $this->createMock(AdapterInterface::class);
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection->method('select')->willReturn($select);
        $connection->expects(self::exactly(2))->method('fetchAssoc')->willReturn($storedStatement === null ? [] : [
            'trg_prefixed_entity_after_insert' => [
                'TRIGGER_NAME' => 'trg_prefixed_entity_after_insert',
                'ACTION_STATEMENT' => $storedStatement,
                'EVENT_OBJECT_TABLE' => 'prefixed_entity',
            ],
        ]);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getSchemaName')->willReturn('shop');

        $views = [];
        foreach ([$statements, array_reverse($statements)] as $position => $viewStatements) {
            $trigger = new Trigger();
            $trigger->setName('trg_prefixed_entity_after_insert');
            foreach ($viewStatements as $statement) {
                $trigger->addStatement($statement);
            }
            $subscription = $this->createMock(Subscription::class);
            $subscription->expects(self::exactly(2))->method('create')->with(false)->willReturnSelf();
            $subscription->method('getTriggers')->willReturn([$trigger]);
            $subscription->expects(self::exactly($position === 0 && $rebuild ? 2 : 0))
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
            'formatting unchanged' => [[$first, $second], "BEGIN\n$first  \n\t$second\nEND;", false],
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
