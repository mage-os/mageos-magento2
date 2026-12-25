<?php

declare(strict_types=1);

// phpcs:disable Magento2.Functions.DiscouragedFunction -- PDO gives binary columns as streams
// phpcs:disable Magento2.Exceptions.TryProcessSystemResources

namespace Morozov\PgCompat\DB\Statement;

/**
 * PDO returns bytea values as streams; Magento expects the strings that MySQL returns for blob columns.
 */
class Postgres extends \Zend_Db_Statement_Pdo
{
    /**
     * @inheritdoc
     */
    public function fetch($style = null, $cursor = null, $offset = null)
    {
        return $this->readStreams(parent::fetch($style, $cursor, $offset));
    }

    /**
     * @inheritdoc
     */
    public function fetchAll($style = null, $col = null)
    {
        return array_map([$this, 'readStreams'], parent::fetchAll($style, $col));
    }

    /**
     * @inheritdoc
     */
    public function fetchColumn($col = 0)
    {
        return $this->readStreams(parent::fetchColumn($col));
    }

    /**
     * Read binary columns, which Postgres returns as streams
     *
     * @param mixed $row
     * @return mixed
     */
    private function readStreams(mixed $row): mixed
    {
        if (is_resource($row)) {
            return stream_get_contents($row);
        }
        if (is_array($row)) {
            foreach ($row as $column => $value) {
                if (is_resource($value)) {
                    $row[$column] = stream_get_contents($value);
                }
            }
        }
        return $row;
    }
}
