<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Customer\Test\Unit\Model;

use Magento\Customer\Model\DisabledNewsletterSubscriptions;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * No subscription operation can report success when the provider is missing.
 */
class DisabledNewsletterSubscriptionsTest extends TestCase
{
    /**
     * @param string $method
     * @param array $args
     */
    #[DataProvider('operations')]
    public function testChangeRejected(string $method, array $args): void
    {
        $this->expectException(LocalizedException::class);
        (new DisabledNewsletterSubscriptions())->$method(...$args);
    }

    /**
     * @return array
     */
    public static function operations(): array
    {
        return [
            ['subscribe', ['customer@example.com', 1]],
            ['unsubscribe', ['customer@example.com', 1, 'code']],
            ['subscribeCustomer', [42, 1]],
            ['unsubscribeCustomer', [42, 1]]
        ];
    }
}
