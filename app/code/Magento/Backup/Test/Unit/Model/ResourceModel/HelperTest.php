<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backup\Test\Unit\Model\ResourceModel;

use Magento\Backup\Model\ResourceModel\Helper;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\TestCase;

class HelperTest extends TestCase
{
    public function testMysqlHeaderKeepsFullVersionString(): void
    {
        $connection = $this->getMockBuilder(Mysql::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getServerVersion', 'fetchRow', 'getConfig'])
            ->getMock();
        $connection->expects($this->never())->method('getServerVersion');
        $connection->expects($this->once())
            ->method('fetchRow')
            ->with("SHOW VARIABLES LIKE 'version'")
            ->willReturn(['Variable_name' => 'version', 'Value' => '8.4.0-log']);
        $connection->method('getConfig')->willReturn(['host' => 'localhost', 'dbname' => 'magento']);

        $this->assertStringContainsString(
            '-- Server version: 8.4.0-log',
            $this->createHelper($connection)->getHeader()
        );
    }

    public function testOtherAdapterWithNullVersionFallsBackToUnknown(): void
    {
        $connection = $this->createMock(VersionedAdapterStub::class);
        $connection->expects($this->never())->method('fetchRow');
        $connection->expects($this->once())->method('getServerVersion')->willReturn(null);
        $connection->method('getConfig')->willReturn(['host' => 'localhost', 'dbname' => 'magento']);

        $this->assertStringContainsString(
            '-- Server version: unknown',
            $this->createHelper($connection)->getHeader()
        );
    }

    private function createHelper(AdapterInterface $connection): Helper
    {
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);

        return new Helper($resource, 'backup', $this->createMock(DateTime::class));
    }
}
