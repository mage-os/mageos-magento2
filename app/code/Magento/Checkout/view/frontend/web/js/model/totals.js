/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */

/**
 * @api
 */
define([
    'ko',
    'Magento_Checkout/js/model/quote',
    'Magento_Customer/js/customer-data'
], function (ko, quote, customerData) {
    'use strict';

    var quoteItems = ko.observable(quote.totals().items),
        cartData = customerData.get('cart'),
        quoteSubtotal = parseFloat(quote.totals().subtotal),
        quoteSubtotalInclTax = parseFloat(quote.totals()['subtotal_incl_tax']),
        subtotalAmount = parseFloat(cartData().subtotalAmount);

    quote.totals.subscribe(function (newValue) {
        quoteItems(newValue.items);
    });

    /**
     * Whether the cart section's subtotal is the given quote subtotal. Totals are rounded to cents, but a
     * sum computed in PHP can carry float noise (30.299999999999997) that the stored value (30.3) has not.
     *
     * @param {Number} amount
     * @return {Boolean}
     */
    function isSectionSubtotal(amount) {
        return Math.abs(amount - subtotalAmount) < 0.005;
    }

    // The cart section's subtotalAmount includes tax when the cart displays the subtotal including
    // tax (or both), so it may match either of the quote's subtotals.
    if (!isNaN(subtotalAmount) &&
        !isSectionSubtotal(quoteSubtotal) &&
        !isSectionSubtotal(quoteSubtotalInclTax) &&
        quoteSubtotal !== 0
    ) {
        customerData.reload(['cart'], false);
    }

    return {
        totals: quote.totals,
        isLoading: ko.observable(false),

        /**
         * @return {Function}
         */
        getItems: function () {
            return quoteItems;
        },

        /**
         * @param {*} code
         * @return {*}
         */
        getSegment: function (code) {
            var i, total;

            if (!this.totals()) {
                return null;
            }

            for (i in this.totals()['total_segments']) { //eslint-disable-line guard-for-in
                total = this.totals()['total_segments'][i];

                if (total.code == code) { //eslint-disable-line eqeqeq
                    return total;
                }
            }

            return null;
        }
    };
});
