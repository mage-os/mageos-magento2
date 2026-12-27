<?php
/**
 * Copyright 2013 Adobe
 * All Rights Reserved.
 */
namespace Magento\CatalogInventory\Model\Source;

use Magento\CatalogInventory\Model\Configuration;

/**
 * Back orders source class
 * @api
 * @since 100.0.2
 *
 * @deprecated 100.3.0 Replaced with Multi Source Inventory
 * @see https://developer.adobe.com/commerce/webapi/rest/inventory/index.html
 * @link https://developer.adobe.com/commerce/webapi/rest/inventory/inventory-api-reference.html
 */
class Backorders implements \Magento\Framework\Option\ArrayInterface
{
    /**
     * List the available backorder policies.
     *
     * @return array
     */
    public function toOptionArray()
    {
        return [
            ['value' => Configuration::BACKORDERS_NO, 'label' => __('No Backorders')],
            [
                'value' => Configuration::BACKORDERS_YES_NONOTIFY,
                'label' => __('Allow Qty Below 0')
            ],
            [
                'value' => Configuration::BACKORDERS_YES_NOTIFY,
                'label' => __('Allow Qty Below 0 and Notify Customer')
            ]
        ];
    }
}
