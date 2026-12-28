/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */

define([
    'Magento_SalesRule/js/view/summary/discount'
], function (discountView) {
    'use strict';

    return function (Shipping) {
        return Shipping.extend({
            /**
             * @return {Boolean}
             */
            haveToShowCoupon: function () {
                return this._super() && !discountView().isDisplayed();
            }
        });
    };
});
