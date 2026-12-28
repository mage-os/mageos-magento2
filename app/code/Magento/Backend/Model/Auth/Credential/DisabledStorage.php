<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backend\Model\Auth\Credential;

use Magento\Framework\Exception\AuthenticationException;

/**
 * Deny admin access when the installation has no admin user provider.
 */
class DisabledStorage implements StorageInterface
{
    /**
     * @inheritdoc
     */
    public function authenticate($username, $password)
    {
        return false;
    }

    /**
     * @inheritdoc
     *
     * @throws AuthenticationException
     */
    public function login($username, $password)
    {
        throw new AuthenticationException(__('Admin sign-in is unavailable.'));
    }

    /**
     * @inheritdoc
     *
     * @throws AuthenticationException
     */
    public function reload()
    {
        throw new AuthenticationException(__('Admin sign-in is unavailable.'));
    }

    /**
     * @inheritdoc
     */
    public function hasAvailableResources()
    {
        return false;
    }

    /**
     * @inheritdoc
     */
    public function setHasAvailableResources($hasResources)
    {
        return $this;
    }
}
