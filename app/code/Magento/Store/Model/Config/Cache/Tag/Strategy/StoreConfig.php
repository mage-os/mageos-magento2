<?php
/**
 * Copyright 2023 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Store\Model\Config\Cache\Tag\Strategy;

use Magento\Framework\App\Cache\Tag\StrategyInterface;
use Magento\Framework\App\Config\ConfigSave;
use Magento\Framework\App\Config\Value;
use Magento\Framework\App\Config\ValueInterface;
use Magento\Framework\DataObject\IdentityInterface;

/**
 * Produce cache tags for store config.
 */
class StoreConfig implements StrategyInterface
{
    /**
     * @var TagGeneratorInterface
     */
    private $tagGenerator;

    /**
     * @param TagGeneratorInterface $tagGenerator
     */
    public function __construct(
        TagGeneratorInterface $tagGenerator
    ) {
        $this->tagGenerator = $tagGenerator;
    }

    /**
     * @inheritdoc
     */
    public function getTags($object): array
    {
        if (!is_object($object)) {
            throw new \InvalidArgumentException('Provided argument is not an object');
        }

        $hasChanged = $object instanceof ValueInterface && $this->hasChanged($object);
        if (!$hasChanged && $object instanceof ValueInterface && ConfigSave::isReloadPending()) {
            // A form posts every field of a section. The other values still apply.
            return [];
        }

        // This strategy replaces the default one, which returns the identities of the object.
        $tags = $object instanceof IdentityInterface ? $object->getIdentities() : [];

        if ($hasChanged) {
            $tags = array_merge($tags, $this->tagGenerator->generateTags($object));
        }

        return $tags;
    }

    /**
     * A deleted override can still carry its old value. An empty override may carry no value at all.
     *
     * @param ValueInterface $config
     * @return bool
     */
    private function hasChanged(ValueInterface $config): bool
    {
        if ($config->isValueChanged()) {
            return true;
        }
        if (!$config instanceof Value) {
            return false;
        }
        if ($config->isDeleted()) {
            return true;
        }

        // The backend model compares loosely. GraphQL exposes distinct strings such as "1" and "01".
        $value = $config->getValue();
        return is_string($value) && is_numeric($value) && $value !== $config->getOldValue();
    }
}
