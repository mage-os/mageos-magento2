<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Cache;

use Magento\Framework\App\Cache\Frontend\Factory;
use Magento\Framework\App\ResourceConnection;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Verify the database frontend against its storage, since a filesystem fallback also passes a round trip.
 */
class SymfonyDatabaseAdapterTest extends TestCase
{
    /**
     * A fresh frontend must be able to read a tagged entry written to the configured tables.
     */
    #[DbIsolation(true)]
    public function testTaggedEntryUsesDatabase(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $factory = $objectManager->get(Factory::class);
        $options = ['backend' => 'database', 'id_prefix' => 'dbtest_'];
        $writer = $factory->create($options);
        self::assertTrue($writer->save('value', 'record', ['test_tag'], 3600));
        self::assertSame('value', $writer->load('record'));

        $resource = $objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $select = $connection->select()
            ->from(['c' => $resource->getTableName('cache')], 'id')
            ->join(['t' => $resource->getTableName('cache_tag')], 't.cache_id = c.id', [])
            ->where('c.id = ?', 'dbtest_RECORD')
            ->where('t.tag = ?', 'TEST_TAG');
        self::assertSame('dbtest_RECORD', $connection->fetchOne($select));

        $reader = $factory->create($options);
        self::assertSame('value', $reader->load('record'));
        self::assertTrue($reader->remove('record'));
        self::assertFalse($writer->load('record'));
        self::assertFalse($connection->fetchOne($select));
    }
}
