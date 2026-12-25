<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB\Setup;

use Magento\Framework\Setup\Declaration\Schema\Dto\Column;
use Morozov\PgCompat\DB\Dialect\TypeMapper;

/**
 * Describes a declared or existing column by what Postgres actually stores.
 *
 * Several MySQL types share one Postgres type (int unsigned and bigint, datetime and timestamp), and display width,
 * charset and engine do not exist there. Two columns with the same signature need no ALTER TABLE.
 */
class ColumnSignature
{
    private const EPOCH = '1970-01-01 00:00:00';

    /**
     * @param TypeMapper $types
     */
    public function __construct(private readonly TypeMapper $types)
    {
    }

    /**
     * Get what makes two columns different
     *
     * @param Column $column
     * @return array
     */
    public function of(Column $column): array
    {
        $params = $column->getDiffSensitiveParams();
        $type = $this->type($column, $params);
        $nullable = method_exists($column, 'isNullable') ? $column->isNullable() : true;
        $identity = (bool) ($params['identity'] ?? false);
        return [
            'type' => $type,
            'nullable' => $nullable,
            'identity' => $identity,
            'on_update' => (bool) ($params['onUpdate'] ?? false),
            'default' => $identity ? null : $this->defaultValue($params['default'] ?? null, $type, $nullable),
        ];
    }

    /**
     * Get the Postgres type of a column
     *
     * @param Column $column
     * @param array $params
     * @return string
     */
    private function type(Column $column, array $params): string
    {
        $declared = $column->getType();
        $type = $this->types->declarativeTypeToPostgres($declared, (bool) ($params['unsigned'] ?? false));
        if ($type === 'numeric') {
            return sprintf('numeric(%d,%d)', $params['precision'] ?? 10, $params['scale'] ?? 0);
        }
        if ($type === 'char' || $type === 'varchar') {
            return sprintf('varchar(%d)', $params['length'] ?? 0);
        }
        // Databases installed by earlier versions have plain timestamps in both cases.
        return $type === TypeMapper::DATETIME ? 'timestamp' : $type;
    }

    /**
     * Get the default value as Postgres stores it
     *
     * @param mixed $default
     * @param string $type
     * @param bool $nullable
     * @return string|null
     */
    private function defaultValue(mixed $default, string $type, bool $nullable): ?string
    {
        if (is_bool($default)) {
            $default = (int) $default;
        }
        if ($default === null || strtoupper((string) $default) === 'NULL') {
            return $nullable ? null : $this->implicitDefault($type);
        }
        if (is_numeric($default) && $type !== 'text' && !str_starts_with($type, 'varchar')) {
            return $type === 'timestamp' ? self::EPOCH : (string) (float) $default;
        }
        return $type === 'timestamp' ? strtoupper((string) $default) : (string) $default;
    }

    /**
     * MySQL fills NOT NULL columns without a default implicitly; the module writes that default out.
     *
     * @param string $type
     * @return string|null
     */
    private function implicitDefault(string $type): ?string
    {
        return match (true) {
            $type === 'text', $type === 'jsonb', $type === 'bytea', str_starts_with($type, 'varchar') => '',
            $type === 'timestamp' => self::EPOCH,
            $type === 'date' => null,
            default => '0',
        };
    }
}
