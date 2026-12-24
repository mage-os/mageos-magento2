<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Persistent\Test\Unit\Model\Plugin;

use Magento\Customer\ViewModel\CustomerDataPreview as Subject;
use Magento\Persistent\Helper\Session as PersistentSession;
use Magento\Persistent\Model\Plugin\CustomerDataPreview;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CustomerDataPreviewTest extends TestCase
{
    /**
     * @param bool $showsGuestGreeting
     * @param bool $isPersistent
     * @param bool $expected
     * @return void
     */
    #[DataProvider('showsGuestGreetingDataProvider')]
    public function testAfterShowsGuestGreeting(bool $showsGuestGreeting, bool $isPersistent, bool $expected): void
    {
        $persistentSession = $this->createStub(PersistentSession::class);
        $persistentSession->method('isPersistent')->willReturn($isPersistent);
        $plugin = new CustomerDataPreview($persistentSession);

        $this->assertSame(
            $expected,
            $plugin->afterShowsGuestGreeting($this->createStub(Subject::class), $showsGuestGreeting)
        );
    }

    /**
     * @return array
     */
    public static function showsGuestGreetingDataProvider(): array
    {
        return [
            'anonymous guest' => [true, false, true],
            'remembered visitor' => [true, true, false],
            'logged in' => [false, false, false],
            'logged in, remembered' => [false, true, false],
        ];
    }
}
