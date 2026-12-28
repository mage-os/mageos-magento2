<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CheckoutApi\Model;

use Magento\Sales\Model\EntityInterface;

/**
 * An invoice or credit memo can use only a portion of the order's taxes.
 */
interface TaxDocumentInterface extends EntityInterface
{
    /**
     * Retrieve the order associated with the document.
     *
     * @return EntityInterface
     */
    public function getOrder();
}
