<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Variable\Model\Config;

use Magento\Framework\DataObject\IdentityInterface;

/**
 * Identities shared by CMS configuration directives and their invalidation after a section save.
 */
class CacheIdentity implements IdentityInterface
{
    public const PREFIX = 'cms_cfg_';

    /**
     * @param string[] $tags
     */
    public function __construct(private readonly array $tags)
    {
    }

    /**
     * @inheritdoc
     */
    public function getIdentities(): array
    {
        return $this->tags;
    }
}
