<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Variable\Model\Variable;

use Magento\Framework\DataObject\IdentityInterface;
use Magento\Variable\Model\Variable;

/**
 * Snapshot the affected tags before the model can be changed again in the same transaction.
 */
class CacheIdentity implements IdentityInterface
{
    public const PREFIX = 'custom_var_';
    public const MISSING = self::PREFIX . 'missing';

    /** @var string[] */
    private readonly array $tags;

    /**
     * @param Variable $variable
     * @param bool $codeChanged
     * @param bool $deleted
     */
    public function __construct(Variable $variable, bool $codeChanged = false, bool $deleted = false)
    {
        $tag = self::PREFIX . (int)$variable->getId();
        if ($deleted) {
            $this->tags = [$tag];
        } elseif ($codeChanged) {
            // Creating or renaming a variable can also resolve previously missing directives.
            $this->tags = [$tag, self::MISSING];
        } else {
            $this->tags = [$tag . '_' . (int)$variable->getStoreId()];
        }
    }

    /**
     * @inheritdoc
     */
    public function getIdentities(): array
    {
        return $this->tags;
    }
}
