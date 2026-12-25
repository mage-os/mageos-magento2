<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Mview;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Mview\View\StateInterface;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

class TriggerCleanerTest extends TestCase
{
    private const VIEW_ID = 'catalog_product_price';

    private const TABLE = 'catalog_product_entity';

    #[DbIsolation(false)]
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
}
