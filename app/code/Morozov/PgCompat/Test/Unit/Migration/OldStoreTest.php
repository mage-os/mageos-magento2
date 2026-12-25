<?php

declare(strict_types=1);

namespace Morozov\PgCompat\Test\Unit\Migration;

use Magento\Framework\App\DeploymentConfig;
use Morozov\PgCompat\Migration\OldStore;
use PHPUnit\Framework\TestCase;

class OldStoreTest extends TestCase
{
    /**
     * @var string
     */
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/postgento-' . uniqid('', true);
        mkdir($this->path . '/app/etc', 0777, true);
        mkdir($this->path . '/var');
        $env = [
            'db' => ['table_prefix' => 'm_', 'connection' => ['default' => ['dbname' => 'old']]],
            'crypt' => ['key' => 'one'],
        ];
        file_put_contents($this->path . '/app/etc/env.php', '<?php return ' . var_export($env, true) . ';');
    }

    protected function tearDown(): void
    {
        foreach (['/var/.maintenance.flag', '/app/etc/env.php'] as $file) {
            if (is_file($this->path . $file)) {
                unlink($this->path . $file);
            }
        }
        foreach (['/var', '/app/etc', '/app', ''] as $folder) {
            rmdir($this->path . $folder);
        }
    }

    public function testClosedStoreWithAKnownKeyIsReady(): void
    {
        touch($this->path . '/var/.maintenance.flag');

        self::assertSame(
            ['connection' => ['dbname' => 'old'], 'prefix' => 'm_', 'problems' => []],
            $this->store("zero\none")->read($this->path . '/')
        );
    }

    public function testOpenStoreIsAProblem(): void
    {
        $problems = $this->store('one')->read($this->path)['problems'];

        self::assertCount(1, $problems);
        self::assertStringContainsString('maintenance mode', $problems[0]);
    }

    public function testOtherEncryptionKeyIsAProblem(): void
    {
        touch($this->path . '/var/.maintenance.flag');

        $problems = $this->store('other')->read($this->path)['problems'];

        self::assertCount(1, $problems);
        self::assertStringContainsString('encryption key', $problems[0]);
    }

    public function testFolderWithoutMagentoIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->store('one')->read($this->path . '/var');
    }

    private function store(string $newKey): OldStore
    {
        $config = $this->createMock(DeploymentConfig::class);
        $config->method('get')->with('crypt/key')->willReturn($newKey);
        return new OldStore($config);
    }
}
