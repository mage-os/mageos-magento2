<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Sales\Model;

use Magento\Quote\Model\Cart\SessionOrderInterfaceFactory;

/**
 * Preserve the session constructor and the concrete order factory used by extensions.
 */
class OrderFactory extends SessionOrderInterfaceFactory
{
}
