<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Authorization\Model\Acl;

/**
 * Identifiers shared by the admin ACL and consumers of role-based permissions.
 */
class Admin
{
    /** Base permission granted to admin roles. */
    public const RESOURCE = 'Magento_Backend::admin';

    /** Invalidate role-specific menus whenever a role changes. */
    public const MENU_CACHE_TAG = 'BACKEND_MAINMENU';
}
