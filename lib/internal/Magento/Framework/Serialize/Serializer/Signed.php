<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Serialize\Serializer;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Config\ConfigOptionsListConstants;
use Magento\Framework\Serialize\SerializerInterface;

/**
 * Prefixes serialized data with an HMAC keyed on the deployment crypt key
 *
 * The signature is checked before the wrapped serializer sees the data, so an entry written by anyone without the key,
 * for example through a shared or exposed cache backend, is rejected instead of being unserialized.
 */
class Signed implements SerializerInterface
{
    private const ALGORITHM = 'sha256';

    /**
     * Length of the raw sha256 HMAC that prefixes the payload
     */
    private const SIGNATURE_LENGTH = 32;

    /**
     * Separates this key from other uses of the crypt key
     */
    private const KEY_CONTEXT = 'mage-os signed serializer';

    /**
     * @var string|null
     */
    private ?string $key = null;

    /**
     * @param SerializerInterface $serializer
     * @param DeploymentConfig $deploymentConfig
     */
    public function __construct(
        private readonly SerializerInterface $serializer,
        private readonly DeploymentConfig $deploymentConfig
    ) {
    }

    /**
     * @inheritDoc
     */
    public function serialize($data)
    {
        $payload = $this->serializer->serialize($data);
        return $this->sign($payload) . $payload;
    }

    /**
     * @inheritDoc
     */
    public function unserialize($string)
    {
        if (!is_string($string) || strlen($string) <= self::SIGNATURE_LENGTH) {
            throw new \InvalidArgumentException('Unable to unserialize value.');
        }
        $payload = substr($string, self::SIGNATURE_LENGTH);
        if (!hash_equals($this->sign($payload), substr($string, 0, self::SIGNATURE_LENGTH))) {
            throw new \InvalidArgumentException('Unable to unserialize value, signature does not match.');
        }
        return $this->serializer->unserialize($payload);
    }

    /**
     * Compute the raw HMAC of a payload
     *
     * @param string $payload
     * @return string
     */
    private function sign(string $payload): string
    {
        return hash_hmac(self::ALGORITHM, $payload, $this->getKey(), true);
    }

    /**
     * Derive the signing key from the current crypt key, read on first use to keep the constructor free of side effects
     *
     * @return string
     * @throws \LogicException
     */
    private function getKey(): string
    {
        if ($this->key === null) {
            $keys = preg_split(
                '/\s+/',
                trim((string)$this->deploymentConfig->get(ConfigOptionsListConstants::CONFIG_PATH_CRYPT_KEY))
            );
            $cryptKey = (string)end($keys);
            if ($cryptKey === '') {
                throw new \LogicException('The deployment crypt key is not set.');
            }
            $this->key = hash_hmac(self::ALGORITHM, self::KEY_CONTEXT, $cryptKey, true);
        }
        return $this->key;
    }
}
