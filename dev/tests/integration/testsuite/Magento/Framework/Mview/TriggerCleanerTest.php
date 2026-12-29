<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Mview;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Ddl\Trigger;
use Magento\Framework\DB\Ddl\TriggerFactory;
use Magento\Framework\Mview\View\StateInterface;
use Magento\Indexer\Test\Fixture\ScheduleMode;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

#[DbIsolation(false)]
class TriggerCleanerTest extends TestCase
{
    private const VIEW_ID = 'catalog_product_price';

    private const TABLE = 'catalog_product_entity';

    private const CUSTOM_TRIGGER = 'trg_test_mview';

    /**
     * @var ResourceConnection
     */
    private $resource;

    /**
     * @var TriggerCleaner
     */
    private $triggerCleaner;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->resource = $objectManager->get(ResourceConnection::class);
        $this->triggerCleaner = $objectManager->create(TriggerCleaner::class);
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        $connection = $this->resource->getConnection();
        foreach ($this->getMviewTriggerNames('newsletter_subscriber') as $triggerName) {
            $connection->dropTrigger($triggerName);
        }
        $connection->dropTrigger(self::CUSTOM_TRIGGER);
    }

    public function testOnlyChangedTriggersAreRebuilt(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $connection = $objectManager->get(ResourceConnection::class)->getConnection();
        $view = $objectManager->create(ViewInterface::class)->load(self::VIEW_ID);
        $wasEnabled = $view->getState()->getMode() === StateInterface::MODE_ENABLED;
        $view->subscribe();
        $cleaner = $objectManager->create(TriggerCleaner::class);

        try {
            $cleaner->removeTriggers();
            $before = $this->getTriggers();
            self::assertNotEmpty($before);

            $cleaner->removeTriggers();
            self::assertSame($before, $this->getTriggers());

            $changed = array_key_first($before);
            $connection->query('DROP TRIGGER ' . $connection->quoteIdentifier($changed));
            $connection->multiQuery(sprintf(
                'CREATE TRIGGER %s %s %s ON %s FOR EACH ROW %s',
                $connection->quoteIdentifier($changed),
                $before[$changed]['ACTION_TIMING'],
                $before[$changed]['EVENT_MANIPULATION'],
                $connection->quoteIdentifier($before[$changed]['EVENT_OBJECT_TABLE']),
                substr_replace($before[$changed]['ACTION_STATEMENT'], "SET @unused = 1;\nEND", -3)
            ));

            $cleaner->removeTriggers();
            $after = $this->getTriggers();
            self::assertSame($before[$changed]['ACTION_STATEMENT'], $after[$changed]['ACTION_STATEMENT']);
            unset($before[$changed], $after[$changed]);
            self::assertSame($before, $after);
        } finally {
            $wasEnabled ? $cleaner->removeTriggers() : $view->unsubscribe();
        }
    }

    /**
     * Get the triggers of the product table together with their creation time
     *
     * @return array
     */
    private function getTriggers(): array
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $select = $connection->select()
            ->from(
                ['information_schema.TRIGGERS'],
                [
                    'TRIGGER_NAME',
                    'ACTION_STATEMENT',
                    'ACTION_TIMING',
                    'EVENT_MANIPULATION',
                    'EVENT_OBJECT_TABLE',
                    'CREATED',
                ]
            )
            ->where('TRIGGER_SCHEMA = DATABASE()')
            ->where('EVENT_OBJECT_TABLE = ?', $resource->getTableName(self::TABLE))
            ->order('TRIGGER_NAME');

        return $connection->fetchAssoc($select);
    }

    /**
     * Mview triggers of a table that no enabled view subscribes to are removed.
     */
    public function testRemovesMviewTriggersOfTableWithoutSubscription(): void
    {
        foreach ($this->getMviewTriggerNames('newsletter_subscriber') as $event => $triggerName) {
            $this->createTrigger(
                $triggerName,
                'newsletter_subscriber',
                $event,
                'INSERT INTO `removed_view_cl` (`entity_id`) VALUES (1);'
            );
        }

        $this->triggerCleaner->removeTriggers();

        $this->assertEmpty(
            array_intersect(
                $this->getMviewTriggerNames('newsletter_subscriber'),
                $this->getDbTriggerNames('newsletter_subscriber')
            )
        );
    }

    /**
     * A custom trigger is kept, even if it has the name mview would give it.
     */
    public function testKeepsCustomTriggerWithMviewName(): void
    {
        $triggerName = $this->getMviewTriggerNames('newsletter_subscriber')[Trigger::EVENT_INSERT];
        $this->createTrigger($triggerName, 'newsletter_subscriber', Trigger::EVENT_INSERT);

        $this->triggerCleaner->removeTriggers();

        $this->assertContains($triggerName, $this->getDbTriggerNames('newsletter_subscriber'));
    }

    /**
     * A trigger that mview did not create is kept, also on a table an enabled view subscribes to.
     */
    #[DataFixture(ScheduleMode::class, ['indexer' => 'catalogrule_rule'])]
    public function testKeepsCustomTriggerOfSubscribedTable(): void
    {
        $this->createTrigger(self::CUSTOM_TRIGGER, 'catalogrule', Trigger::EVENT_INSERT);

        $this->triggerCleaner->removeTriggers();

        $this->assertEmpty(
            array_diff(
                [...array_values($this->getMviewTriggerNames('catalogrule')), self::CUSTOM_TRIGGER],
                $this->getDbTriggerNames('catalogrule')
            )
        );
    }

    /**
     * Create a trigger after the given event on the table.
     *
     * @param string $triggerName
     * @param string $table
     * @param string $event
     * @param string $statement
     * @return void
     */
    private function createTrigger(
        string $triggerName,
        string $table,
        string $event,
        string $statement = 'SET @mview_trigger_test = 1;'
    ): void {
        $trigger = Bootstrap::getObjectManager()->create(TriggerFactory::class)->create()
            ->setName($triggerName)
            ->setTime(Trigger::TIME_AFTER)
            ->setEvent($event)
            ->setTable($this->resource->getTableName($table))
            ->addStatement($statement);
        $this->resource->getConnection()->createTrigger($trigger);
    }

    /**
     * Get the names mview gives to the triggers of a table, keyed by event.
     *
     * @param string $table
     * @return string[]
     */
    private function getMviewTriggerNames(string $table): array
    {
        $names = [];
        foreach (Trigger::getListOfEvents() as $event) {
            $names[$event] = strtolower(
                $this->resource->getTriggerName($this->resource->getTableName($table), Trigger::TIME_AFTER, $event)
            );
        }

        return $names;
    }

    /**
     * Get the names of the triggers that exist in the database for a table.
     *
     * @param string $table
     * @return string[]
     */
    private function getDbTriggerNames(string $table): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from('information_schema.TRIGGERS', ['TRIGGER_NAME'])
            ->where('TRIGGER_SCHEMA = ?', $this->resource->getSchemaName(ResourceConnection::DEFAULT_CONNECTION))
            ->where('EVENT_OBJECT_TABLE = ?', $this->resource->getTableName($table));

        return $connection->fetchCol($select);
    }
}
