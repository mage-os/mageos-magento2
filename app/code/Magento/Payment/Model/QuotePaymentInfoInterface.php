<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Payment\Model;

/**
 * Payment information with an associated quote.
 */
interface QuotePaymentInfoInterface extends InfoInterface
{
    /**
     * Get the quote used to build the gateway request.
     *
     * @return \Magento\Quote\Model\Quote
     */
    public function getQuote();
}
