<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Quote\Model;

use Magento\CheckoutApi\Model\SessionCartInterfaceFactory;

/**
 * Keep the legacy factory type available to the checkout session.
 *
 * @method \Magento\Quote\Model\Quote create(array $data = [])
 */
class QuoteFactory extends SessionCartInterfaceFactory
{
}
