<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB\Connection;

use Morozov\PgCompat\DB\Connection\ConnectionFactory;
use PHPUnit\Framework\TestCase;

class ConnectionFactoryTest extends TestCase
{
    /**
     * @var ConnectionFactory
     */
    private ConnectionFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new ConnectionFactory();
    }

    public function testNormalizeStripsMysqlKeysAndSplitsHostPort(): void
    {
        $normalized = $this->factory->normalize([
            'host' => 'postgres:5432',
            'dbname' => 'magento',
            'model' => 'mysql4',
            'engine' => 'postgresql',
            'active' => '1',
            'type' => 'pdo_pgsql',
            'driver_options' => [\PDO::MYSQL_ATTR_MULTI_STATEMENTS => false],
        ]);
        $this->assertSame('postgres', $normalized['host']);
        $this->assertSame('5432', $normalized['port']);
        $this->assertArrayNotHasKey('engine', $normalized);
        $this->assertArrayNotHasKey('model', $normalized);
    }

    public function testNormalizeRejectsSeparatePort(): void
    {
        $this->expectException(\Zend_Db_Adapter_Exception::class);
        $this->factory->normalize(['host' => 'localhost', 'port' => 5432]);
    }

    public function testDsnIncludesPortWhenSet(): void
    {
        $this->assertSame(
            'pgsql:host=db;dbname=magento;port=5432',
            $this->factory->dsn(['host' => 'db', 'dbname' => 'magento', 'port' => '5432'])
        );
        $this->assertSame(
            'pgsql:host=db;dbname=magento',
            $this->factory->dsn(['host' => 'db', 'dbname' => 'magento'])
        );
    }

    public function testKeepsConnectionsOpenOnlyForWebRequestsThatAskForIt(): void
    {
        $web = new ConnectionFactory('fpm-fcgi');
        $this->assertTrue($web->isPersistent(['persistent' => '1']));
        $this->assertFalse($web->isPersistent(['persistent' => '0']));
        $this->assertFalse($web->isPersistent([]));
        $this->assertFalse((new ConnectionFactory('cli'))->isPersistent(['persistent' => '1']));
    }
}
