<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\GraphQl\Model\Config;

use Magento\Framework\Config\ReaderInterface;

/**
 * Apply enum fallbacks to the store schema after all configured readers have contributed.
 */
class SchemaReader implements ReaderInterface
{
    /**
     * @param ReaderInterface $reader
     * @param string[] $fallbacks Descriptions keyed by enum name
     */
    public function __construct(
        private readonly ReaderInterface $reader,
        private readonly array $fallbacks = []
    ) {
    }

    /**
     * @inheritdoc
     */
    public function read($scope = null): array
    {
        $schema = $this->reader->read($scope);
        foreach ($this->fallbacks as $type => $description) {
            if (($schema[$type]['items'] ?? null) === []) {
                $schema[$type]['items']['UNAVAILABLE'] = [
                    'name' => 'unavailable',
                    '_value' => 'UNAVAILABLE',
                    'description' => $description,
                ];
            }
        }
        return $schema;
    }
}
