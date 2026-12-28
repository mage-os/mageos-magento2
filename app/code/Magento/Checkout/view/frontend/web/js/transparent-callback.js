/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
define([
    'jquery',
    'Magento_Ui/js/model/messageList',
    'mage/translate',
    'Magento_Checkout/js/model/full-screen-loader',
    'Magento_Checkout/js/model/quote',
    'Magento_Checkout/js/action/place-order',
    'Magento_Checkout/js/action/redirect-on-success'
], function ($, messageList, $t, fullScreenLoader, quote, placeOrder, redirectOnSuccess) {
    'use strict';

    /** Release the parent checkout after a failed payment. */
    function stop() {
        $(window).trigger('clearTimeout');
        fullScreenLoader.stopLoader();
    }

    return {
        /**
         * @param {String} message
         */
        error: function (message) {
            stop();
            messageList.addErrorMessage({
                message: $t(message)
            });
        },

        /** Submit the selected method once the payment iframe returns. */
        complete: function () {
            $(window).trigger('clearTimeout');
            $.when(placeOrder({
                method: quote.paymentMethod().method
            })).done(function () {
                redirectOnSuccess.execute();
            }).fail(stop);
        }
    };
});
