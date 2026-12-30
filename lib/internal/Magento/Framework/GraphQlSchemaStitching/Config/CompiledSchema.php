<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\GraphQlSchemaStitching\Config;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem\Driver\File;

/**
 * Local copy of the merged GraphQL schema as a PHP file that OPcache keeps in shared memory
 *
 * The files are named after the hash of the cached schema, so a changed schema never meets an outdated copy. A file
 * is only included once OPcache holds it. Everything else falls back to the schema in the config cache.
 */
class CompiledSchema
{
    private const DIRECTORY = 'graphql_schema';

    /**
     * OPcache skips files that are only seconds old, see opcache.file_update_protection
     */
    private const FILE_AGE = 10;

    /**
     * Seconds between two attempts to compile the same schema, in case OPcache doesn't accept it
     */
    private const RETRY_DELAY = 60;

    /**
     * Seconds after which the files of earlier schemas are removed
     */
    private const LIFETIME = 3600;

    /**
     * Share of the OPcache memory that has to stay free for other code
     */
    private const RESERVED_MEMORY = 0.1;

    /**
     * @var DirectoryList
     */
    private $directoryList;

    /**
     * @var File
     */
    private $file;

    /**
     * @param DirectoryList $directoryList
     * @param File $file
     */
    public function __construct(DirectoryList $directoryList, File $file)
    {
        $this->directoryList = $directoryList;
        $this->file = $file;
    }

    /**
     * Check whether this PHP process uses OPcache and may write to generated/metadata
     *
     * @return bool
     */
    public function isAvailable(): bool
    {
        return function_exists('opcache_compile_file')
            && filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN)
            && (PHP_SAPI !== 'cli' || filter_var(ini_get('opcache.enable_cli'), FILTER_VALIDATE_BOOLEAN))
            && !ini_get('opcache.restrict_api')
            && is_writable($this->directoryList->getPath(DirectoryList::GENERATED_METADATA));
    }

    /**
     * Load a schema from OPcache
     *
     * @param string $hash
     * @return array|null Null when OPcache doesn't hold this schema
     */
    public function load(string $hash): ?array
    {
        if (!$this->isCompiled($hash)) {
            return null;
        }
        $schema = include $this->getPath($hash);
        return is_array($schema) ? $schema : null;
    }

    /**
     * Write a schema to a PHP file and add it to OPcache
     *
     * @param string $hash
     * @param array $schema
     * @return void
     */
    public function save(string $hash, array $schema): void
    {
        if (!$this->isHash($hash) || $this->isCompiled($hash) || !$this->hasFreeMemory()) {
            return;
        }
        try {
            if ($this->claimAttempt($hash) && !$this->containsObjects($schema)) {
                $this->write($this->getPath($hash), '<?php return ' . var_export($schema, true) . ";\n");
                opcache_compile_file($this->getPath($hash));
                $this->removeOutdatedFiles($hash);
            }
        } catch (FileSystemException $exception) {
            // The config cache still serves the schema
            return;
        }
    }

    /**
     * Check whether OPcache holds the file of a schema
     *
     * @param string $hash
     * @return bool
     */
    private function isCompiled(string $hash): bool
    {
        return $this->isHash($hash)
            && is_file($this->getPath($hash))
            && opcache_is_script_cached($this->getPath($hash));
    }

    /**
     * The hash comes from the cache and becomes part of an included path
     *
     * @param string $hash
     * @return bool
     */
    private function isHash(string $hash): bool
    {
        return preg_match('/^[a-f0-9]{64}$/D', $hash) === 1;
    }

    /**
     * Get the absolute path of a schema file
     *
     * @param string $hash
     * @param string $extension
     * @return string
     */
    private function getPath(string $hash, string $extension = 'php'): string
    {
        return $this->getDirectory() . '/' . $hash . '.' . $extension;
    }

    /**
     * Get the absolute path of the directory with the schema files
     *
     * @return string
     */
    private function getDirectory(): string
    {
        return $this->directoryList->getPath(DirectoryList::GENERATED_METADATA) . '/' . self::DIRECTORY;
    }

    /**
     * A full OPcache would compile other files again on every request
     *
     * @return bool
     */
    private function hasFreeMemory(): bool
    {
        $status = opcache_get_status(false);
        if (!$status || $status['cache_full'] || $status['restart_pending']) {
            return false;
        }
        $memory = $status['memory_usage'];
        $total = $memory['used_memory'] + $memory['free_memory'] + $memory['wasted_memory'];
        return $memory['free_memory'] > $total * self::RESERVED_MEMORY;
    }

    /**
     * Let one request at a time compile a schema, and not right after another one tried
     *
     * @param string $hash
     * @return bool
     * @throws FileSystemException
     */
    private function claimAttempt(string $hash): bool
    {
        $this->file->createDirectory($this->getDirectory());
        $lock = $this->getPath($hash, 'lock');
        if ($this->file->isExists($lock) && $this->file->stat($lock)['mtime'] > time() - self::RETRY_DELAY) {
            return false;
        }
        return $this->file->touch($lock);
    }

    /**
     * Objects can't be restored from a PHP file
     *
     * @param array $schema
     * @return bool
     */
    private function containsObjects(array $schema): bool
    {
        $found = false;
        array_walk_recursive($schema, static function ($value) use (&$found) {
            $found = $found || is_object($value);
        });
        return $found;
    }

    /**
     * Replace a file at once and leave an identical one alone, other PHP processes may have it in their OPcache
     *
     * @param string $path
     * @param string $source
     * @return void
     * @throws FileSystemException
     */
    private function write(string $path, string $source): void
    {
        if ($this->file->isExists($path) && $this->file->fileGetContents($path) === $source) {
            return;
        }
        $temporaryPath = $path . '.' . getmypid() . '.tmp';
        $this->file->filePutContents($temporaryPath, $source);
        $this->file->touch($temporaryPath, time() - self::FILE_AGE);
        $this->file->rename($temporaryPath, $path);
        opcache_invalidate($path, true);
    }

    /**
     * Remove the files of earlier schemas from the disk and from OPcache
     *
     * @param string $currentHash
     * @return void
     * @throws FileSystemException
     */
    private function removeOutdatedFiles(string $currentHash): void
    {
        foreach ($this->file->readDirectory($this->getDirectory()) as $path) {
            if (!str_starts_with(basename($path), $currentHash)
                && $this->file->stat($path)['mtime'] < time() - self::LIFETIME
            ) {
                opcache_invalidate($path, true);
                $this->file->deleteFile($path);
            }
        }
    }
}
