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
        subtotalAmount = parseFloat(cartData().subtotalAmount),
        displayMode = window.checkoutConfig && window.checkoutConfig.reviewTotalsDisplayMode,
        sectionSubtotal = quoteSubtotal;

    quote.totals.subscribe(function (newValue) {
        quoteItems(newValue.items);
    });

    // The cart section's subtotalAmount includes tax when the cart displays the subtotal including
    // tax (or both), so compare it with the quote subtotal of the configured mode only: a stale
    // amount excl. tax can equal the current amount incl. tax.
    if ((displayMode === 'including' || displayMode === 'both') && !isNaN(quoteSubtotalInclTax)) {
        sectionSubtotal = quoteSubtotalInclTax;
    }

    // Totals are rounded to cents, but a sum computed in PHP can carry float noise
    // (30.299999999999997) that the stored value (30.3) has not.
    if (!isNaN(subtotalAmount) &&
        !(Math.abs(sectionSubtotal - subtotalAmount) < 0.005) &&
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
