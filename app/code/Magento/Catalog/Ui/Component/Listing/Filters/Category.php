<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Ui\Component\Listing\Filters;

use Magento\Ui\Component\Filters\Type\Select;

/**
 * Load the category tree only when rendering the filter configuration.
 */
class Category extends Select
{
    /**
     * @inheritdoc
     */
    public function prepare(): void
    {
        $context = $this->getContext();
        if ($context->getAcceptType() === 'json' && !$context->getRequestParam('componentJson')) {
            $this->optionsProvider = null;
        }
        parent::prepare();
    }
}
