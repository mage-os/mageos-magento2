<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Quote\Model\Cart;

/**
 * A session cannot have a previous order when the order provider is absent.
 */
class MissingOrder implements SessionOrderInterface
{
    /**
     * @inheritdoc
     */
    public function getId()
    {
        return null;
    }

    /**
     * @inheritdoc
     */
    public function getIncrementId()
    {
        return null;
    }

    /**
     * @inheritdoc
     */
    public function load($modelId, $field = null)
    {
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function loadByIncrementId($incrementId)
    {
        return $this;
    }
}
