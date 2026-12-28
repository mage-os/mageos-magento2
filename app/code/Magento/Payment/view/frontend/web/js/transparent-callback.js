/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
define([
    'jquery',
    'Magento_Ui/js/model/messageList',
    'mage/translate'
], function ($, messageList, $t) {
    'use strict';

    /**
     * A standalone payment form cannot submit an order.
     *
     * @param {String} message
     */
    function error(message) {
        $(window).trigger('clearTimeout');
        messageList.addErrorMessage({
            message: $t(message)
        });
    }

    return {
        error: error,

        /** Report an unavailable checkout to the parent form. */
        complete: function () {
            error('Checkout is unavailable.');
        }
    };
});
