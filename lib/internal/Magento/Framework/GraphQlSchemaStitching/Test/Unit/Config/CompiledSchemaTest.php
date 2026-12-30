<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

// The CLI usually runs without OPcache. These replace its functions for the class under test.
// phpcs:disable PSR1.Files.SideEffects, Squiz.Functions.GlobalFunction, PSR1.Classes.ClassDeclaration
namespace Magento\Framework\GraphQlSchemaStitching\Config;

use Magento\Framework\GraphQlSchemaStitching\Test\Unit\Config\CompiledSchemaTest;

/**
 * @param string $name
 * @return bool
 */
function function_exists(string $name): bool
{
    return \function_exists(__NAMESPACE__ . '\\' . $name);
}

/**
 * @param string $option
 * @return string|false
 */
function ini_get(string $option): string|false
{
    return CompiledSchemaTest::$settings[$option] ?? \ini_get($option);
}

/**
 * @param string $path
 * @return bool
 */
function opcache_is_script_cached(string $path): bool
{
    return isset(CompiledSchemaTest::$cachedFiles[$path]);
}

/**
 * @param string $path
 * @return bool
 */
function opcache_compile_file(string $path): bool
{
    CompiledSchemaTest::$compilations++;
    if (CompiledSchemaTest::$acceptFiles && filemtime($path) < time() - 2) {
        CompiledSchemaTest::$cachedFiles[$path] = true;
    }
    return true;
}

/**
 * @param string $path
 * @return bool
 */
function opcache_invalidate(string $path): bool
{
    unset(CompiledSchemaTest::$cachedFiles[$path]);
    return true;
}

/**
 * @return array
 */
function opcache_get_status(): array
{
    return CompiledSchemaTest::$status;
}

namespace Magento\Framework\GraphQlSchemaStitching\Test\Unit\Config;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\GraphQlSchemaStitching\Config\CompiledSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CompiledSchemaTest extends TestCase
{
    private const SCHEMA = ['Query' => ['name' => "Quote ' and \\ and <?php", 'required' => false, 'type' => null]];

    private const HASH = 'a000000000000000000000000000000000000000000000000000000000000000';

    private const OTHER_HASH = 'b000000000000000000000000000000000000000000000000000000000000000';

    /**
     * @var array
     */
    public static array $settings;

    /**
     * @var array
     */
    public static array $cachedFiles;

    /**
     * @var int
     */
    public static int $compilations;

    /**
     * @var bool
     */
    public static bool $acceptFiles;

    /**
     * @var array
     */
    public static array $status;

    /**
     * @var string
     */
    private string $root;

    /**
     * @var CompiledSchema
     */
    private CompiledSchema $compiledSchema;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        self::$settings = ['opcache.enable' => '1', 'opcache.enable_cli' => '1', 'opcache.restrict_api' => ''];
        self::$cachedFiles = [];
        self::$compilations = 0;
        self::$acceptFiles = true;
        self::$status = self::opcacheStatus(50);

        $this->root = sys_get_temp_dir() . '/' . uniqid('compiled_schema_', true);
        mkdir($this->root);
        $directoryList = $this->createStub(DirectoryList::class);
        $directoryList->method('getPath')->willReturn($this->root);
        $this->compiledSchema = new CompiledSchema($directoryList, new File());
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        (new File())->deleteDirectory($this->root);
    }

    public function testLoadsASavedSchema(): void
    {
        $this->assertTrue($this->compiledSchema->isAvailable());
        $this->assertNull($this->compiledSchema->load(self::HASH));

        $this->compiledSchema->save(self::HASH, self::SCHEMA);

        $this->assertSame(self::SCHEMA, $this->compiledSchema->load(self::HASH));
        $this->assertNull($this->compiledSchema->load(self::OTHER_HASH));
    }

    /**
     * @param string $option
     * @param string $value
     */
    #[DataProvider('unavailableDataProvider')]
    public function testIsUnavailableWithoutUsableOpcache(string $option, string $value): void
    {
        self::$settings[$option] = $value;

        $this->assertFalse($this->compiledSchema->isAvailable());
    }

    /**
     * @return array
     */
    public static function unavailableDataProvider(): array
    {
        return [
            'OPcache is off' => ['opcache.enable', '0'],
            'OPcache is off on the command line' => ['opcache.enable_cli', '0'],
            'OPcache functions are restricted' => ['opcache.restrict_api', '/opcache-dashboard'],
        ];
    }

    public function testIsUnavailableWithoutTheMetadataDirectory(): void
    {
        rmdir($this->root);
        $available = $this->compiledSchema->isAvailable();
        mkdir($this->root);

        $this->assertFalse($available);
    }

    public function testNeverIncludesAFileThatOpcacheDoesNotHold(): void
    {
        $this->compiledSchema->save(self::HASH, self::SCHEMA);
        self::$cachedFiles = [];

        $this->assertNull($this->compiledSchema->load(self::HASH));
    }

    public function testReplacesAManipulatedFileBeforeCompilingIt(): void
    {
        mkdir($this->root . '/graphql_schema');
        file_put_contents($this->getFile(self::HASH), '<?php throw new \Exception("executed");');

        $this->compiledSchema->save(self::HASH, self::SCHEMA);

        $this->assertSame(self::SCHEMA, $this->compiledSchema->load(self::HASH));
    }

    public function testKeepsAnIdenticalFileForOtherProcesses(): void
    {
        $this->compiledSchema->save(self::HASH, self::SCHEMA);
        touch($this->getFile(self::HASH), 1000000000);
        unlink($this->root . '/graphql_schema/' . self::HASH . '.lock');
        self::$cachedFiles = [];

        $this->compiledSchema->save(self::HASH, self::SCHEMA);
        clearstatcache();

        $this->assertSame(1000000000, filemtime($this->getFile(self::HASH)));
        $this->assertSame(self::SCHEMA, $this->compiledSchema->load(self::HASH));
    }

    public function testWaitsBeforeItTriesARejectedFileAgain(): void
    {
        self::$acceptFiles = false;
        $this->compiledSchema->save(self::HASH, self::SCHEMA);
        $this->compiledSchema->save(self::HASH, self::SCHEMA);
        $this->assertSame(1, self::$compilations);

        touch($this->root . '/graphql_schema/' . self::HASH . '.lock', time() - 61);
        $this->compiledSchema->save(self::HASH, self::SCHEMA);
        $this->assertSame(2, self::$compilations);
        $this->assertNull($this->compiledSchema->load(self::HASH));
    }

    /**
     * @param array $status
     */
    #[DataProvider('noMemoryDataProvider')]
    public function testLeavesTheLastOpcacheMemoryToOtherCode(array $status): void
    {
        self::$status = $status;

        $this->compiledSchema->save(self::HASH, self::SCHEMA);

        $this->assertSame(0, self::$compilations);
        $this->assertDirectoryDoesNotExist($this->root . '/graphql_schema');
    }

    /**
     * @return array
     */
    public static function noMemoryDataProvider(): array
    {
        return [
            'less than 10% free' => [self::opcacheStatus(9)],
            'full' => [['cache_full' => true] + self::opcacheStatus(50)],
            'about to restart' => [['restart_pending' => true] + self::opcacheStatus(50)],
        ];
    }

    public function testRemovesOnlyTheOutdatedFilesOfEarlierSchemas(): void
    {
        $this->compiledSchema->save(self::OTHER_HASH, self::SCHEMA);
        $this->compiledSchema->save(self::HASH, self::SCHEMA);
        $this->assertFileExists($this->getFile(self::OTHER_HASH));

        touch($this->getFile(self::OTHER_HASH), time() - 3601);
        $this->compiledSchema->save(str_replace('a', 'c', self::HASH), self::SCHEMA);

        $this->assertFileDoesNotExist($this->getFile(self::OTHER_HASH));
        $this->assertArrayNotHasKey($this->getFile(self::OTHER_HASH), self::$cachedFiles);
        $this->assertSame(self::SCHEMA, $this->compiledSchema->load(self::HASH));
    }

    public function testIgnoresAHashThatIsNotOne(): void
    {
        $hash = '../' . self::HASH;
        self::$cachedFiles[$this->getFile($hash)] = true;
        file_put_contents($this->root . '/' . self::HASH . '.php', '<?php return [];');

        $this->assertNull($this->compiledSchema->load($hash));
        $this->compiledSchema->save($hash, self::SCHEMA);
        $this->assertSame(0, self::$compilations);
    }

    public function testDoesNotCompileObjects(): void
    {
        $this->compiledSchema->save(self::HASH, ['Query' => ['fields' => [new \stdClass()]]]);

        $this->assertSame(0, self::$compilations);
    }

    public function testKeepsWorkingWhenTheFileCanNotBeWritten(): void
    {
        file_put_contents($this->root . '/graphql_schema', 'not a directory');

        $this->compiledSchema->save(self::HASH, self::SCHEMA);

        $this->assertNull($this->compiledSchema->load(self::HASH));
    }

    /**
     * @param int $freeMemory
     * @return array
     */
    private static function opcacheStatus(int $freeMemory): array
    {
        return [
            'cache_full' => false,
            'restart_pending' => false,
            'memory_usage' => [
                'used_memory' => 90 - $freeMemory,
                'free_memory' => $freeMemory,
                'wasted_memory' => 10,
            ],
        ];
    }

    /**
     * @param string $hash
     * @return string
     */
    private function getFile(string $hash): string
    {
        return $this->root . '/graphql_schema/' . $hash . '.php';
    }
}
