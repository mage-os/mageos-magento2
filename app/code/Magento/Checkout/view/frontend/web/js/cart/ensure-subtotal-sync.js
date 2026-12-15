/**
 * Copyright 2025 Adobe
 * All Rights Reserved.
 */

/**
 * Reloads the cart form once when the row totals disagree with the quote's subtotal.
 *
 * The form is not replaced while a quantity has unsaved edits or an item's gift options form is open.
 *
 * Rows are read in the mode they are displayed in (checkoutConfig.reviewItemPriceDisplayMode,
 * i.e. tax/cart_display/price) and compared with the matching field of the totals model
 * (subtotal_incl_tax or subtotal), not with formatted text. Row prices are parsed exactly with
 * checkoutConfig.priceFormat's separators and summed as integers at their displayed precision.
 * The check runs on init and on every change of quote.getTotals(), and the cart-synced flag is
 * checked right before sending, so at most one reload is applied per page. A reload that would
 * discard an edit is dropped instead and clears the flag, so a later change can send another.
 */
define([
    'jquery',
    'require'
], function ($, require) {
    'use strict';

    /**
     * Whether a separator in a rendered price is the given symbol. A whitespace group symbol
     * matches any space: ICU and the PHP formatter use U+00A0 and U+202F interchangeably.
     *
     * @param {String} separator
     * @param {String} symbol
     * @returns {Boolean}
     */
    function isSymbol(separator, symbol)
    {
        const space = /^[\s\u00a0\u202f]+$/;

        return separator === symbol || space.test(separator) && space.test(symbol);
    }

    /**
     * Parse a formatted price exactly, as an integer in units of its last displayed digit.
     *
     * The fraction is whatever follows the decimal symbol, whatever requiredPrecision says: the PHP
     * formatter can show decimals for a currency whose locale pattern has none. Text that does not
     * follow priceFormat's separators is unparsable: the PHP currency formatter uses ICU's monetary
     * separator, which can differ from priceFormat's decimal symbol (fr_CH renders "600.00 €" while
     * decimalSymbol is ","), and guessing would read such a price a hundred times too large.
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
            decimal = format.decimalSymbol || '.',
            group = format.groupSymbol || ',',
            groupLength = format.groupLength || 3,
            // Digit runs and the separators between them: "1.234,56" is 1 . 234 , 56.
            parts = span ? span[0].split(/([^0-9]+)/) : [],
            runs = [];
        let fraction = '',
            i,
            negative,
            value;

        if (!span) {
            return null;
        }

        for (i = 1; i < parts.length; i += 2) {
            if (isSymbol(parts[i], decimal) && i === parts.length - 2) {
                fraction = parts[i + 1];
            } else if (!isSymbol(parts[i], group) || parts[i + 1].length !== groupLength) {
                // Unknown separator, a second decimal symbol, or a group of the wrong size.
                return null;
            }
        }

        for (i = 0; i < parts.length - (fraction ? 2 : 0); i += 2) {
            runs.push(parts[i]);
        }

        // Any minus before the digits: "-1,50 €", "-€ 1,50" (de_AT), U+2212.
        negative = /[-\u2212]/.test(source.slice(0, span.index));
        value = parseInt(runs.join('') + fraction, 10);

        return {
            value: negative ? -value : value,
            digits: fraction.length
        };
    }

    /**
     * Whether the form holds input the shopper has not saved: a quantity changed without updating
     * the cart (Luma keeps the saved quantity in data-item-qty), or an item's gift options form
     * left open. Magento_GiftMessage renders the form, .gift-options, in the row's actions, and
     * removes it when the options are saved or cancelled.
     *
     * @returns {Boolean}
     */
    function hasPendingEdits()
    {
        const $form = $('#form-validate');

        return $form.find('.gift-content._active .gift-options').length > 0 ||
            $form.find('[data-role="cart-item-qty"]').filter(function () {
                const saved = $(this).attr('data-item-qty');

                return saved !== undefined && Number($(this).val()) !== Number(saved);
            }).length > 0;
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

            // Replacing the form would discard the edit; the shopper's next update reloads the page.
            if (!rows || isNaN(summary) || rows.value === summary || hasPendingEdits()) {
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
                    // A quantity may have been changed while the request was in flight.
                    if (hasPendingEdits()) {
                        $body.data('cart-synced', false);

                        return;
                    }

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
