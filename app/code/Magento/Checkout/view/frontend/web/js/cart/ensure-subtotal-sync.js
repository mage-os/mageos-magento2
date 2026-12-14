/**
 * Copyright 2025 Adobe
 * All Rights Reserved.
 */

/**
 * Reloads the cart form once when the row totals disagree with the quote's subtotal.
 *
 * Rows are read in the mode they are displayed in (checkoutConfig.reviewItemPriceDisplayMode,
 * i.e. tax/cart_display/price) and compared with the matching field of the totals model
 * (subtotal_incl_tax or subtotal), not with formatted text. Row prices are parsed exactly with
 * checkoutConfig.priceFormat's decimal symbol and summed as integers at their displayed precision.
 * The check runs on init and on every change of quote.getTotals(), and the cart-synced flag is
 * checked right before sending, so at most one reload goes out per page.
 */
define([
    'jquery',
    'require'
], function ($, require) {
    'use strict';

    /**
     * Parse a formatted price exactly, as an integer in units of its last displayed digit.
     *
     * The fraction is whatever follows the last decimal symbol, whatever requiredPrecision says:
     * the PHP formatter can show decimals for a currency whose locale pattern has none.
     *
     * @param {String} text
     * @param {Object} format checkoutConfig.priceFormat
     * @returns {Object|null} {value, digits}: "1.234,56 €" is {value: 123456, digits: 2}
     */
    function parseAmount(text, format)
    {
        const source = String(text || ''),
            // From the first to the last digit: drops the currency symbol and surrounding whitespace.
            span = source.match(/[0-9](?:.*[0-9])?/),
            number = span ? span[0] : '',
            decimal = format.decimalSymbol || '.',
            // Any minus before the digits: "-1,50 €", "-€ 1,50" (de_AT), U+2212.
            negative = span !== null && /[-\u2212]/.test(source.slice(0, span.index)),
            cut = number.lastIndexOf(decimal),
            whole = (cut > -1 ? number.slice(0, cut) : number).replace(/[^0-9]/g, ''),
            fraction = cut > -1 ? number.slice(cut + decimal.length).replace(/[^0-9]/g, '') : '',
            value = parseInt(whole + fraction || '0', 10);

        if (!span) {
            return null;
        }

        return {
            value: negative ? -value : value,
            digits: fraction.length
        };
    }

    return function initEnsureSubtotalSync()
    {
        const checkoutConfig = window.checkoutConfig,
            $body = $('body'),
            inclTax = !!checkoutConfig && checkoutConfig.reviewItemPriceDisplayMode === 'including',
            // 'both' renders both prices per row; compare the excl. ones, as core does.
            rowSelector = '.col.subtotal ' +
                (inclTax ? '.price-including-tax' : '.price-excluding-tax') + ' .cart-price',
            totalsKey = inclTax ? 'subtotal_incl_tax' : 'subtotal';

        // Check if already synced on the body element (persists across form replacements)
        if ($body.data('cart-synced') || !checkoutConfig || !checkoutConfig.priceFormat) {
            return;
        }

        /**
         * Exact sum of the displayed row totals, at the most decimals any row shows, or null when
         * the rows cannot represent the whole subtotal (pager, MSRP "--" rows, items without
         * subtotal, unparsable text).
         *
         * @returns {Object|null} {value, digits}, as parseAmount() returns them
         */
        function rowsTotal()
        {
            const $form = $('#form-validate'),
                $items = $form.find('#shopping-cart-table tbody.cart.item'),
                amounts = $items.find(rowSelector).map(function () {
                    return parseAmount($(this).text(), checkoutConfig.priceFormat);
                }).get(),
                digits = Math.max.apply(null, amounts.map(function (amount) {
                    return amount.digits;
                }));

            // Skip when cart uses pagination; visible rows don't represent full subtotal.
            // map().get() drops the null of an unparsable row, so the counts differ then too.
            if (!$items.length || $form.find('.cart-products-toolbar').length ||
                amounts.length !== $items.length) {
                return null;
            }

            return {
                value: amounts.reduce(function (sum, amount) {
                    return sum + amount.value * Math.pow(10, digits - amount.digits);
                }, 0),
                digits: digits
            };
        }

        /**
         * @param {Object} totals quote totals
         */
        function check(totals)
        {
            if ($body.data('cart-synced') || !totals || totals[totalsKey] === undefined ||
                totals[totalsKey] === null) {
                return;
            }

            const rows = rowsTotal(),
                // Rounded once, to the precision the rows are displayed with.
                summary = rows && Math.round(Number(totals[totalsKey]) * Math.pow(10, rows.digits));

            if (!rows || isNaN(summary) || rows.value === summary) {
                return;
            }

            // Mark as synced immediately to prevent multiple calls
            $body.data('cart-synced', true);

            // Reload cart content via AJAX
            $body.trigger('processStart');
            $.ajax({
                url: window.location.href,
                type: 'GET',
                data: {
                    ajax: 1
                },
                success: function (response) {
                    $('#form-validate').replaceWith($(response).find('#form-validate'));
                    // Reinitialize widgets on new content
                    $('#form-validate').trigger('contentUpdated');
                },
                error: function () {
                    $body.data('cart-synced', false);
                },
                complete: function () {
                    $body.trigger('processStop');
                }
            });
        }

        // Loaded lazily: the quote model reads window.checkoutConfig when it is defined, so it must not
        // load on pages without it.
        require(['Magento_Checkout/js/model/quote'], function (quote) {
            check(quote.getTotals()());
            quote.getTotals().subscribe(check);
        });
    };
});
