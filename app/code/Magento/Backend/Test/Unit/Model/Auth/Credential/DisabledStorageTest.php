<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backend\Test\Unit\Model\Auth\Credential;

use Magento\Backend\Model\Auth\Credential\DisabledStorage;
use Magento\Framework\Exception\AuthenticationException;
use PHPUnit\Framework\TestCase;

/**
 * An installation without admin users must deny both new and existing sessions.
 */
class DisabledStorageTest extends TestCase
{
    public function testDenyLogin(): void
    {
        $storage = new DisabledStorage();
        self::assertFalse($storage->authenticate('user', 'password'));
        self::assertFalse($storage->setHasAvailableResources(true)->hasAvailableResources());
        $this->expectException(AuthenticationException::class);
        $storage->login('user', 'password');
    }

    public function testDenyExistingSession(): void
    {
        $this->expectException(AuthenticationException::class);
        (new DisabledStorage())->reload();
    }
}
