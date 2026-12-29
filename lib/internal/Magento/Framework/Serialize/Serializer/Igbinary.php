<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Serialize\Serializer;

use Magento\Framework\Serialize\SerializerInterface;

/**
 * Compact binary format for large internal arrays, based on the optional igbinary PHP extension
 *
 * Unserializing can instantiate objects, so never pass in data from outside the application.
 */
class Igbinary implements SerializerInterface
{
    /**
     * Check whether the igbinary extension is loaded
     *
     * @return bool
     */
    public function isAvailable(): bool
    {
        return extension_loaded('igbinary');
    }

    /**
     * @inheritDoc
     */
    public function serialize($data)
    {
        if (is_resource($data)) {
            throw new \InvalidArgumentException('Unable to serialize value.');
        }
        return igbinary_serialize($data);
    }

    /**
     * @inheritDoc
     */
    public function unserialize($string)
    {
        if (!is_string($string) || $string === '') {
            throw new \InvalidArgumentException('Unable to unserialize value.');
        }
        set_error_handler(
            static function () {
                throw new \InvalidArgumentException('Unable to unserialize value, string is corrupted.');
            }
        );
        try {
            return igbinary_unserialize($string);
        } finally {
            restore_error_handler();
        }
    }
}
