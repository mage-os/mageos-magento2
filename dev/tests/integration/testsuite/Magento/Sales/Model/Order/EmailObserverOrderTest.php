<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Sales\Model\Order;

use Magento\Framework\Event\Config\Reader;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

class EmailObserverOrderTest extends TestCase
{
    public function testOrderEmailPrecedesInvoiceEmail(): void
    {
        $reader = Bootstrap::getObjectManager()->get(Reader::class);
        $expected = ['sendEmail', 'sendInvoiceEmail'];
        foreach (['frontend', 'webapi_rest', 'webapi_soap'] as $area) {
            $events = $reader->read($area);
            $names = array_keys($events['sales_model_service_quote_submit_success']);
            self::assertSame($expected, array_values(array_intersect($names, $expected)), $area);
        }
    }
}
