<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Quote\Model\Cart;

/**
 * Minimal order lookups used by the customer and admin cart sessions.
 */
interface SessionOrderInterface
{
    /**
     * @return int|string|null
     */
    public function getId();

    /**
     * @return string|null
     */
    public function getIncrementId();

    /**
     * @param int|string $modelId
     * @param string|null $field
     * @return $this
     */
    public function load($modelId, $field = null);

    /**
     * @param string $incrementId
     * @return $this
     */
    public function loadByIncrementId($incrementId);
}
