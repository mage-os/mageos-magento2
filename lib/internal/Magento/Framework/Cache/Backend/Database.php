<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

/**
 * Tables declaration:
 *
 * CREATE TABLE IF NOT EXISTS `cache` (
 *      `id` VARCHAR(255) NOT NULL,
 *      `data` mediumblob,
 *      `create_time` int(11),
 *      `update_time` int(11),
 *      `expire_time` int(11),
 *      PRIMARY KEY  (`id`),
 *      KEY `IDX_EXPIRE_TIME` (`expire_time`)
 * )ENGINE=InnoDB DEFAULT CHARSET=utf8;
 *
 * CREATE TABLE IF NOT EXISTS `cache_tag` (
 *      `tag` VARCHAR(255) NOT NULL,
 *      `cache_id` VARCHAR(255) NOT NULL,
 *      KEY `IDX_TAG` (`tag`),
 *      KEY `IDX_CACHE_ID` (`cache_id`),
 *      CONSTRAINT `FK_CORE_CACHE_TAG` FOREIGN KEY (`cache_id`)
 *      REFERENCES `cache` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
 * ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
 */

namespace Magento\Framework\Cache\Backend;

use Magento\Framework\Cache\CacheConstants;
use Magento\Framework\Cache\Exception\CacheException;
use Magento\Framework\DB\Adapter\DeadlockException;

/**
 * Database cache backend.
 *
 * Magento-native cache backend using database storage.
 */
class Database extends AbstractBackend implements ExtendedBackendInterface
{
    private const EXPIRED_BATCH_SIZE = 500;
    private const MAX_ATTEMPTS = 5;

    /**
     * Available options
     *
     * @var array available options
     */
    protected $_options = [
        'adapter' => '',
        'adapter_callback' => '',
        'data_table' => '',
        'data_table_callback' => '',
        'tags_table' => '',
        'tags_table_callback' => '',
        'store_data' => true,
        'infinite_loop_flag' => false,
    ];

    /**
     * @var \Magento\Framework\DB\Adapter\AdapterInterface
     */
    protected $_connection = null;

    /**
     * Constructor
     *
     * @param array $options associative array of options
     * @throws CacheException
     */
    public function __construct($options = [])
    {
        parent::__construct($options);
        if (empty($this->_options['adapter_callback'])) {
            if (!$this->_options['adapter'] instanceof \Magento\Framework\DB\Adapter\AdapterInterface) {
                throw new CacheException(
                    __('Option "adapter" should be declared and extend \Magento\Framework\DB\Adapter\AdapterInterface!')
                );
            }
        }
        if (empty($this->_options['data_table']) && empty($this->_options['data_table_callback'])) {
            throw new CacheException(__('Option "data_table" or "data_table_callback" should be declared!'));
        }
        if (empty($this->_options['tags_table']) && empty($this->_options['tags_table_callback'])) {
            throw new CacheException(__('Option "tags_table" or "tags_table_callback" should be declared!'));
        }
    }

    /**
     * Get DB adapter
     *
     * @return \Magento\Framework\DB\Adapter\AdapterInterface
     * @throws CacheException
     */
    protected function _getConnection()
    {
        if (!$this->_connection) {
            if (!empty($this->_options['adapter_callback'])) {
                $connection = call_user_func($this->_options['adapter_callback']);
            } else {
                $connection = $this->_options['adapter'];
            }
            if (!$connection instanceof \Magento\Framework\DB\Adapter\AdapterInterface) {
                throw new CacheException(
                    __('DB Adapter should be declared and extend \Magento\Framework\DB\Adapter\AdapterInterface')
                );
            } else {
                $this->_connection = $connection;
            }
        }
        return $this->_connection;
    }

    /**
     * Get table name where data is stored
     *
     * @return string
     * @throws CacheException
     */
    protected function _getDataTable()
    {
        if (empty($this->_options['data_table'])) {
            $this->setOption('data_table', call_user_func($this->_options['data_table_callback']));
            if (empty($this->_options['data_table'])) {
                throw new CacheException(__('Failed to detect data_table option'));
            }
        }
        return $this->_options['data_table'];
    }

    /**
     * Get table name where tags are stored
     *
     * @return string
     * @throws CacheException
     */
    protected function _getTagsTable()
    {
        if (empty($this->_options['tags_table'])) {
            $this->setOption('tags_table', call_user_func($this->_options['tags_table_callback']));
            if (empty($this->_options['tags_table'])) {
                throw new CacheException(__('Failed to detect tags_table option'));
            }
        }
        return $this->_options['tags_table'];
    }

    /**
     * Test if a cache is available for the given id and (if yes) return it (false else)
     *
     * Note : return value is always "string" (unserialization is done by the core not by the backend)
     *
     * @param string $id Cache id
     * @param boolean $doNotTestCacheValidity If set to true, the cache validity won't be tested
     * @return string|false cached datas
     * @throws CacheException
     */
    public function load($id, $doNotTestCacheValidity = false)
    {
        if ($this->_options['store_data'] && !$this->_options['infinite_loop_flag']) {
            $this->_options['infinite_loop_flag'] = true;
            $select = $this->_getConnection()->select()->from(
                $this->_getDataTable(),
                'data'
            )->where('id=:cache_id');

            if (!$doNotTestCacheValidity) {
                $select->where('expire_time=0 OR expire_time>?', time());
            }
            $result = $this->_getConnection()->fetchOne($select, ['cache_id' => $id]);
            $this->_options['infinite_loop_flag'] = false;
            return $result;
        } else {
            return false;
        }
    }

    /**
     * Test if a cache is available or not (for the given id)
     *
     * @param string $id cache id
     * @return mixed|false (a cache is not available) or "last modified" timestamp (int) of the available cache record
     * @throws CacheException
     */
    public function test($id)
    {
        if ($this->_options['store_data'] && !$this->_options['infinite_loop_flag']) {
            $this->_options['infinite_loop_flag'] = true;
            $select = $this->_getConnection()->select()->from(
                $this->_getDataTable(),
                'update_time'
            )->where(
                'id=:cache_id'
            )->where(
                'expire_time=0 OR expire_time>?',
                time()
            );
            $result = $this->_getConnection()->fetchOne($select, ['cache_id' => $id]);
            $this->_options['infinite_loop_flag'] = false;
            return $result;
        } else {
            return false;
        }
    }

    /**
     * Save some string datas into a cache record
     *
     * Note : $data is always "string" (serialization is done by the
     * core not by the backend)
     *
     * @param string $data Datas to cache
     * @param string $id Cache id
     * @param string[] $tags Array of strings, the cache record will be tagged by each string entry
     * @param int|bool $specificLifetime Integer to set a specific lifetime or null for infinite lifetime
     * @return bool true if no problem
     * @throws \Zend_Db_Statement_Exception
     * @throws CacheException
     */
    public function save($data, $id, $tags = [], $specificLifetime = null)
    {
        return $this->writeDataAndTags(function ($connection) use ($data, $id, $tags, $specificLifetime) {
            if (!$this->_options['store_data']) {
                return $this->_saveTags($id, $tags);
            }
            $dataTable = $this->_getDataTable();
            $lifetime = $this->getLifetime($specificLifetime);
            $time = time();
            $expire = $lifetime === 0 || $lifetime === null ? 0 : $time + $lifetime;

            $idCol = $connection->quoteIdentifier('id');
            $dataCol = $connection->quoteIdentifier('data');
            $createCol = $connection->quoteIdentifier('create_time');
            $updateCol = $connection->quoteIdentifier('update_time');
            $expireCol = $connection->quoteIdentifier('expire_time');

            $query = "INSERT INTO {$dataTable} ({$idCol}, {$dataCol}, {$createCol}, {$updateCol}, {$expireCol}) " .
                "VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE {$dataCol}=VALUES({$dataCol}), " .
                "{$updateCol}=VALUES({$updateCol}), {$expireCol}=VALUES({$expireCol})";

            // An identical upsert affects zero rows but still needs to save any new tags.
            $result = $connection->query($query, [$id, $data, $time, $time, $expire])->rowCount();
            return $result !== false && $this->_saveTags($id, $tags);
        });
    }

    /**
     * Remove a cache record
     *
     * @param string $id Cache id
     * @return int|boolean Number of affected rows or false on failure
     * @throws CacheException
     */
    public function remove($id)
    {
        return $this->removeMany([$id]);
    }

    /**
     * Remove cached data and its index rows in the same transaction.
     *
     * @param string[] $ids
     * @return int|bool
     */
    public function removeMany(array $ids): int|bool
    {
        if (!$this->_options['store_data']) {
            return false;
        }
        if (!$ids) {
            return 0;
        }
        return $this->writeDataAndTags(function ($connection) use ($ids) {
            $result = $connection->delete($this->_getDataTable(), ['id IN (?)' => $ids]);
            $connection->delete($this->_getTagsTable(), ['cache_id IN (?)' => $ids]);
            return $result;
        });
    }

    /**
     * Serialize changes to a key and its tag rows. Connection setup may itself access the cache.
     *
     * @param callable $operation
     * @return int|bool
     */
    private function writeDataAndTags(callable $operation): int|bool
    {
        if ($this->_options['infinite_loop_flag']) {
            return false;
        }
        $this->_options['infinite_loop_flag'] = true;
        try {
            if (!$this->_options['store_data']) {
                return $operation(null);
            }
            $connection = $this->_getConnection();
            // A deadlock also rolls back the transaction of the caller. Only the caller can repeat that one.
            $attempts = $connection->getTransactionLevel() === 0 ? self::MAX_ATTEMPTS : 1;
            while (true) {
                try {
                    return $this->executeInTransaction($connection, $operation);
                } catch (DeadlockException $exception) {
                    if (--$attempts === 0) {
                        throw $exception;
                    }
                }
            }
        } finally {
            $this->_options['infinite_loop_flag'] = false;
        }
    }

    /**
     * Commit the changes of an operation, unless it fails.
     *
     * @param \Magento\Framework\DB\Adapter\AdapterInterface $connection
     * @param callable $operation
     * @return int|bool
     */
    private function executeInTransaction($connection, callable $operation): int|bool
    {
        $connection->beginTransaction();
        try {
            $result = $operation($connection);
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
        if ($result === false) {
            $connection->rollBack();
        } else {
            $connection->commit();
        }
        return $result;
    }

    /**
     * Clean some cache records
     *
     * Available modes are :
     * CacheConstants::CLEANING_MODE_ALL (default)    => remove all cache entries ($tags is not used)
     * CacheConstants::CLEANING_MODE_OLD              => remove too old cache entries ($tags is not used)
     * CacheConstants::CLEANING_MODE_MATCHING_TAG     => remove cache entries matching all given tags
     *                                               ($tags can be an array of strings or a single string)
     * CacheConstants::CLEANING_MODE_NOT_MATCHING_TAG => remove cache entries not {matching one of the given tags}
     *                                               ($tags can be an array of strings or a single string)
     * CacheConstants::CLEANING_MODE_MATCHING_ANY_TAG => remove cache entries matching any given tags
     *                                               ($tags can be an array of strings or a single string)
     *
     * @param string $mode Clean mode
     * @param string[] $tags Array of tags
     * @return boolean true if no problem
     * @throws CacheException
     */
    public function clean($mode = CacheConstants::CLEANING_MODE_ALL, $tags = [])
    {
        if ($mode === CacheConstants::CLEANING_MODE_OLD) {
            return $this->cleanOld();
        }
        $result = false;
        if (!$this->_options['infinite_loop_flag']) {
            $this->_options['infinite_loop_flag'] = true;
            $connection = $this->_getConnection();
            switch ($mode) {
                case CacheConstants::CLEANING_MODE_ALL:
                    $result = $this->cleanAll($connection);
                    break;
                case CacheConstants::CLEANING_MODE_MATCHING_TAG:
                case CacheConstants::CLEANING_MODE_NOT_MATCHING_TAG:
                case CacheConstants::CLEANING_MODE_MATCHING_ANY_TAG:
                    $result = $this->_cleanByTags($mode, $tags);
                    break;
                default:
                    throw new CacheException(__('Invalid mode for clean() method'));
            }
            $this->_options['infinite_loop_flag'] = false;
        }

        return $result;
    }

    /**
     * Return an array of stored cache ids
     *
     * @return string[] array of stored cache ids (string)
     * @throws CacheException
     */
    public function getIds()
    {
        if ($this->_options['store_data']) {
            $select = $this->_getConnection()->select()->from($this->_getDataTable(), 'id');
            return $this->_getConnection()->fetchCol($select);
        } else {
            return [];
        }
    }

    /**
     * Return an array of stored tags
     *
     * @return string[] array of stored tags (string)
     * @throws CacheException
     */
    public function getTags()
    {
        $select = $this->_getConnection()->select()->from($this->_getTagsTable(), 'tag')->distinct(true);
        return $this->_getConnection()->fetchCol($select);
    }

    /**
     * Return an array of stored cache ids which match given tags
     *
     * In case of multiple tags, a logical AND is made between tags
     *
     * @param string[] $tags array of tags
     * @return string[] array of matching cache ids (string)
     * @throws CacheException
     */
    public function getIdsMatchingTags($tags = [])
    {
        $tags = array_values(array_unique((array)$tags));
        if (!$tags) {
            return [];
        }
        // Almost every entry has the scope tags. Joining lets the database start with the rarest tag.
        $connection = $this->_getConnection();
        $select = $connection->select()
            ->from(['tag_0' => $this->_getTagsTable()], 'cache_id')
            ->where('tag_0.tag = ?', array_shift($tags));
        foreach ($tags as $index => $tag) {
            $alias = 'tag_' . ($index + 1);
            $select->join(
                [$alias => $this->_getTagsTable()],
                $connection->quoteInto("{$alias}.cache_id = tag_0.cache_id AND {$alias}.tag = ?", $tag),
                []
            );
        }
        return $connection->fetchCol($select);
    }

    /**
     * Return an array of stored cache ids which don't match given tags
     *
     * In case of multiple tags, a logical OR is made between tags
     *
     * @param string[] $tags array of tags
     * @return string[] array of not matching cache ids (string)
     * @throws CacheException
     */
    public function getIdsNotMatchingTags($tags = [])
    {
        return array_diff($this->getIds(), $this->getIdsMatchingAnyTags($tags));
    }

    /**
     * Return an array of stored cache ids which match any given tags
     *
     * In case of multiple tags, a logical AND is made between tags
     *
     * @param string[] $tags array of tags
     * @return string[] array of any matching cache ids (string)
     * @throws CacheException
     */
    public function getIdsMatchingAnyTags($tags = [])
    {
        $select = $this->_getConnection()->select()->from(
            $this->_getTagsTable(),
            'cache_id'
        )->distinct(
            true
        )->where(
            'tag IN(?)',
            $tags
        );
        return $this->_getConnection()->fetchCol($select);
    }

    /**
     * Return the filling percentage of the backend storage
     *
     * @return int integer between 0 and 100
     */
    public function getFillingPercentage()
    {
        return 1;
    }

    /**
     * Return an array of metadatas for the given cache id
     *
     * The array must include these keys :
     * - expire : the expire timestamp
     * - tags : a string array of tags
     * - mtime : timestamp of last modification time
     *
     * @param string $id cache id
     * @return array|false array of metadatas (false if the cache id is not found)
     * @throws CacheException
     */
    public function getMetadatas($id)
    {
        $select = $this->_getConnection()->select()->from($this->_getTagsTable(), 'tag')->where('cache_id=?', $id);
        $tags = $this->_getConnection()->fetchCol($select);

        $select = $this->_getConnection()->select()->from($this->_getDataTable())->where('id=?', $id);
        $data = $this->_getConnection()->fetchRow($select);
        $res = false;
        if ($data) {
            $res = ['expire' => $data['expire_time'], 'mtime' => $data['update_time'], 'tags' => $tags];
        }
        return $res;
    }

    /**
     * Give (if possible) an extra lifetime to the given cache id
     *
     * @param string $id cache id
     * @param int $extraLifetime
     * @return boolean true if ok
     * @throws CacheException
     */
    public function touch($id, $extraLifetime)
    {
        if ($this->_options['store_data']) {
            return $this->_getConnection()->update(
                $this->_getDataTable(),
                ['expire_time' => new \Zend_Db_Expr('expire_time+' . $extraLifetime)],
                ['id=?' => $id, 'expire_time = 0 OR expire_time>?' => time()]
            );
        } else {
            return true;
        }
    }

    /**
     * Return an associative array of capabilities (booleans) of the backend
     *
     * The array must include these keys :
     * - automatic_cleaning (is automating cleaning necessary)
     * - tags (are tags supported)
     * - expired_read (is it possible to read expired cache records
     *                 (for doNotTestCacheValidity option for example))
     * - priority does the backend deal with priority when saving
     * - infinite_lifetime (is infinite lifetime can work with this backend)
     * - get_list (is it possible to get the list of cache ids and the complete list of tags)
     *
     * @return array associative of with capabilities
     */
    public function getCapabilities()
    {
        return [
            'automatic_cleaning' => true,
            'tags' => true,
            'expired_read' => true,
            'priority' => false,
            'infinite_lifetime' => true,
            'get_list' => true
        ];
    }

    /**
     * Save tags related to specific id
     *
     * @param string $id
     * @param string[] $tags
     * @return bool
     * @throws CacheException
     */
    protected function _saveTags($id, $tags)
    {
        if (!is_array($tags)) {
            $tags = [$tags];
        }
        if (empty($tags) && !$this->_options['store_data']) {
            return true;
        }

        $connection = $this->_getConnection();
        $tagsTable = $this->_getTagsTable();
        $select = $connection->select()->from($tagsTable, 'tag')->where('cache_id=?', $id);

        $existingTags = $connection->fetchCol($select);
        $obsoleteTags = array_diff($existingTags, $tags);
        if ($this->_options['store_data'] && $obsoleteTags) {
            $connection->delete($tagsTable, ['cache_id = ?' => $id, 'tag IN (?)' => $obsoleteTags]);
        }
        $insertTags = array_diff($tags, $existingTags);
        if (!empty($insertTags)) {
            $query = 'INSERT IGNORE INTO ' . $tagsTable . ' (tag, cache_id) VALUES ';
            $bind = [];
            $lines = [];
            foreach ($insertTags as $tag) {
                $lines[] = '(?, ?)';
                $bind[] = $tag;
                $bind[] = $id;
            }
            $query .= implode(',', $lines);
            $connection->query($query, $bind);
        }
        $result = true;
        return $result;
    }

    /**
     * Remove cache data by tags with specified mode
     *
     * @param string $mode
     * @param string[] $tags
     * @return bool
     * @throws CacheException
     * @throws \Zend_Db_Statement_Exception
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     */
    protected function _cleanByTags($mode, $tags)
    {
        if ($this->_options['store_data']) {
            $connection = $this->_getConnection();
            $select = $connection->select()->from($this->_getTagsTable(), 'cache_id');
            switch ($mode) {
                case CacheConstants::CLEANING_MODE_MATCHING_TAG:
                    $select->where('tag IN (?)', $tags)->group('cache_id')->having('COUNT(cache_id)=' . count($tags));
                    break;
                case CacheConstants::CLEANING_MODE_NOT_MATCHING_TAG:
                    $select->where('tag NOT IN (?)', $tags);
                    break;
                case CacheConstants::CLEANING_MODE_MATCHING_ANY_TAG:
                    $select->where('tag IN (?)', $tags);
                    break;
                default:
                    throw new CacheException(__('Invalid mode for _cleanByTags() method'));
            }

            $result = true;
            $ids = [];
            $counter = 0;
            $stmt = $connection->query($select);
            while ($row = $stmt->fetch()) {
                $ids[] = $row['cache_id'];
                $counter++;
                if ($counter > 100) {
                    $result = $result && $connection->delete($this->_getDataTable(), ['id IN (?)' => $ids]);
                    $ids = [];
                    $counter = 0;
                }
            }
            if (!empty($ids)) {
                $result = $result && $connection->delete($this->_getDataTable(), ['id IN (?)' => $ids]);
            }
            return $result;
        } else {
            return true;
        }
    }

    /**
     * Clean all cache entries
     *
     * @param \Magento\Framework\DB\Adapter\AdapterInterface $connection
     * @return bool
     * @throws CacheException
     */
    private function cleanAll(\Magento\Framework\DB\Adapter\AdapterInterface $connection)
    {
        // An entry saved in between may lose its data, but never its tags: no tag clean could find it afterwards.
        $result = $connection->query('TRUNCATE TABLE ' . $this->_getTagsTable());
        if ($this->_options['store_data']) {
            $result = $result && $connection->query('TRUNCATE TABLE ' . $this->_getDataTable());
        }
        return $result;
    }

    /**
     * Remove expired entries and their index rows in batches, so that other requests only wait briefly.
     *
     * @return bool
     * @throws CacheException
     */
    private function cleanOld(): bool
    {
        if (!$this->_options['store_data']) {
            return true;
        }
        $connection = $this->_getConnection();
        do {
            // Do not lock the rows here. An entry refreshed in the meantime is only cached again.
            $select = $connection->select()
                ->from($this->_getDataTable(), 'id')
                ->where('expire_time > 0')
                ->where('expire_time <= ?', time())
                ->limit(self::EXPIRED_BATCH_SIZE);
            $ids = $connection->fetchCol($select);
            if ($this->removeMany($ids) === false) {
                return false;
            }
        } while (count($ids) === self::EXPIRED_BATCH_SIZE);

        return true;
    }
}
