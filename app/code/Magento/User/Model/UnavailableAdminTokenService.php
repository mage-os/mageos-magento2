<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\User\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Integration\Api\AdminTokenServiceInterface;

/**
 * Do not issue tokens or claim revocation without a token provider.
 */
class UnavailableAdminTokenService implements AdminTokenServiceInterface
{
    /**
     * @inheritdoc
     */
    public function createAdminAccessToken($username, $password)
    {
        throw new LocalizedException(__('Admin access tokens are unavailable.'));
    }

    /**
     * @inheritdoc
     */
    public function revokeAdminAccessToken($adminId)
    {
        return false;
    }
}
