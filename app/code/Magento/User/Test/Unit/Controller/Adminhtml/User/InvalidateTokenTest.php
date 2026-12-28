<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\User\Test\Unit\Controller\Adminhtml\User;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Integration\Api\AdminTokenServiceInterface;
use Magento\User\Controller\Adminhtml\User\InvalidateToken;
use Magento\User\Helper\ForceSignIn;
use Magento\User\Model\UnavailableAdminTokenService;
use PHPUnit\Framework\TestCase;

/**
 * A session can be invalidated even if no access token provider is installed.
 */
class InvalidateTokenTest extends TestCase
{
    public function testTokenCreationUnavailable(): void
    {
        $this->expectException(LocalizedException::class);
        (new UnavailableAdminTokenService())->createAdminAccessToken('user', 'password');
    }

    public function testMissingProviderSignsOutAndReportsIncompleteRevocation(): void
    {
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects(self::never())->method('addSuccess');
        $messages->expects(self::once())->method('addWarningMessage');
        $this->invalidate(new UnavailableAdminTokenService(), $messages);
    }

    public function testRevocationWithProvider(): void
    {
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects(self::once())->method('addSuccess');
        $messages->expects(self::never())->method('addWarningMessage');
        $tokens = $this->createMock(AdminTokenServiceInterface::class);
        $tokens->expects(self::once())->method('revokeAdminAccessToken')->with(42)->willReturn(true);
        $this->invalidate($tokens, $messages);
    }

    /**
     * Execute the action and ensure the admin session is invalidated.
     *
     * @param AdminTokenServiceInterface $tokens
     * @param ManagerInterface $messages
     * @return void
     */
    private function invalidate(AdminTokenServiceInterface $tokens, ManagerInterface $messages): void
    {
        $request = $this->createMock(RequestInterface::class);
        $request->expects(self::once())->method('getParam')->with('user_id')->willReturn(42);
        $forceSignIn = $this->createMock(ForceSignIn::class);
        $forceSignIn->expects(self::once())->method('updateAdminSessionStatus')->with(42);
        $action = (new ObjectManager($this))->getObject(InvalidateToken::class, [
            'request' => $request,
            'response' => $this->createStub(HttpInterface::class),
            'tokenService' => $tokens,
            'forceSignIn' => $forceSignIn,
            'messageManager' => $messages,
        ]);
        $action->execute();
    }
}
