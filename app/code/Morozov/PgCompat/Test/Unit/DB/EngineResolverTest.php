<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\DB;

use Magento\Framework\App\DeploymentConfig;
use Morozov\PgCompat\DB\EngineResolver;
use PHPUnit\Framework\TestCase;

class EngineResolverTest extends TestCase
{
    public function testIsPostgresWhenDefaultConnectionIsPostgres(): void
    {
        $config = $this->createMock(DeploymentConfig::class);
        $config->method('get')->with('db/connection/default')->willReturn(['engine' => 'postgresql']);
        $this->assertTrue((new EngineResolver($config))->isPostgres());
    }

    public function testIsNotPostgresForMysql(): void
    {
        $config = $this->createMock(DeploymentConfig::class);
        $config->method('get')->with('db/connection/default')->willReturn(['engine' => 'mysql']);
        $this->assertFalse((new EngineResolver($config))->isPostgres());
    }

    public function testIsNotPostgresWhenDefaultIsMissing(): void
    {
        $config = $this->createMock(DeploymentConfig::class);
        $config->method('get')->willReturn(null);
        $this->assertFalse((new EngineResolver($config))->isPostgres());
    }
}
