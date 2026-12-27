<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\GraphQl\Plugin;

use Magento\Framework\GraphQlSchemaStitching\GraphQlReader;

/**
 * An enum must have at least one value, even if all modules contributing values are absent.
 */
class OptionalEnumValues
{
    /**
     * @param string[] $fallbacks Descriptions keyed by enum name
     */
    public function __construct(private readonly array $fallbacks = [])
    {
    }

    /**
     * Only opt-in enums receive an unmapped value. Never change a contributed or filtered-out enum.
     *
     * @param GraphQlReader $subject
     * @param array $schema
     * @return array
     */
    public function afterRead(GraphQlReader $subject, array $schema): array
    {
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
