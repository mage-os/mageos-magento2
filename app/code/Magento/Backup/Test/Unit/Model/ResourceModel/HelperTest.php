<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Backup\Test\Unit\Model\ResourceModel;

use Magento\Backup\Model\ResourceModel\Helper;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\TestCase;

class HelperTest extends TestCase
{
    public function testHeaderUsesServerVersion(): void
    {
        $connection = $this->getMockBuilder(Mysql::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getServerVersion', 'fetchRow', 'getConfig'])
            ->getMock();
        $connection->expects($this->once())->method('getServerVersion')->willReturn('8.4.0');
        $connection->expects($this->never())->method('fetchRow');
        $connection->method('getConfig')->willReturn([
            'host' => 'localhost',
            'dbname' => 'magento',
        ]);

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);

        $helper = new Helper($resource, 'backup', $this->createMock(DateTime::class));

        $this->assertStringContainsString('-- Server version: 8.4.0', $helper->getHeader());
    }
}
