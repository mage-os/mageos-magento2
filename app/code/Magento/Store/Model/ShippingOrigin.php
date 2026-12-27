<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Store\Model;

/**
 * Origin used for both tax calculations and shipping quotes.
 */
class ShippingOrigin
{
    public const XML_PATH_ORIGIN_COUNTRY_ID = 'shipping/origin/country_id';

    public const XML_PATH_ORIGIN_REGION_ID = 'shipping/origin/region_id';

    public const XML_PATH_ORIGIN_CITY = 'shipping/origin/city';

    public const XML_PATH_ORIGIN_POSTCODE = 'shipping/origin/postcode';
}
