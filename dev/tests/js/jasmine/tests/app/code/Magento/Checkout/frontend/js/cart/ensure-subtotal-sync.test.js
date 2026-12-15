/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */

/* eslint-disable max-nested-callbacks */
/*jscs:disable jsDoc*/
define([
    'squire',
    'jquery',
    'ko'
], function (Squire, $, ko) {
    'use strict';

    describe('Magento_Checkout/js/cart/ensure-subtotal-sync', function () {
        var injector,
            usFormat = {
                pattern: '$%s',
                decimalSymbol: '.',
                groupSymbol: ',',
                groupLength: 3,
                requiredPrecision: 2,
                precision: 2,
                integerRequired: false
            },
            euFormat = {
                pattern: '%s €',
                decimalSymbol: ',',
                groupSymbol: '.',
                groupLength: 3,
                requiredPrecision: 2,
                precision: 2,
                integerRequired: false
            },
            kwdFormat = {
                pattern: '%s KWD',
                decimalSymbol: '.',
                groupSymbol: ',',
                groupLength: 3,
                requiredPrecision: 3,
                precision: 3,
                integerRequired: false
            },
            frChFormat = {
                pattern: '%s €',
                decimalSymbol: ',',
                groupSymbol: '\u202f',
                groupLength: 3,
                requiredPrecision: 2,
                precision: 2,
                integerRequired: false
            },
            totals = ko.observable(null),
            quote = {
                getTotals: function () {
                    return totals;
                }
            },
            originalCheckoutConfig,
            ensureSubtotalSync,
            ajaxRequests;

        /**
         * @param {String|null} incl
         * @param {String|null} excl
         * @param {Number} [qty] saved quantity, renders Luma's qty input
         * @returns {String}
         */
        function row(incl, excl, qty) {
            var html = '<tbody class="cart item"><tr>';

            if (qty !== undefined) {
                html += '<td class="col qty"><input class="input-text qty" data-role="cart-item-qty" ' +
                    'value="' + qty + '" data-item-qty="' + qty + '"/></td>';
            }

            html += '<td class="col subtotal">';

            if (incl !== null) {
                html += '<span class="price-including-tax"><span class="cart-price">' +
                    '<span class="price">' + incl + '</span></span></span>';
            }

            if (excl !== null) {
                html += '<span class="price-excluding-tax"><span class="cart-price">' +
                    '<span class="price">' + excl + '</span></span></span>';
            }

            return html + '</td></tr></tbody>';
        }

        /**
         * Cart form with the given rows and the summary subtotal as the totals template shows it.
         *
         * @param {String[]} rows
         * @param {String} summary
         * @param {Boolean} [pager]
         */
        function render(rows, summary, pager) {
            $('<div id="ensure-subtotal-sync-fixture">' +
                '<form id="form-validate">' +
                (pager ? '<div class="cart-products-toolbar"></div>' : '') +
                '<table id="shopping-cart-table">' + rows.join('') + '</table>' +
                '</form>' +
                '<div id="cart-totals"><table><tr class="totals sub"><td class="amount">' +
                '<span class="price">' + summary + '</span></td></tr></table></div>' +
                '</div>').appendTo('body');
        }

        /**
         * Initialises the component and waits until it has subscribed to the quote totals.
         * Gives up after 400 ms so that an implementation that never subscribes still gets asserted.
         *
         * @param {Function} done
         */
        function init(done) {
            var started = Date.now(),
                subscriptions = totals.getSubscriptionsCount();

            ensureSubtotalSync({}, document.getElementById('form-validate'));

            (function poll() {
                if (totals.getSubscriptionsCount() > subscriptions || Date.now() - started > 400) {
                    done();
                } else {
                    setTimeout(poll, 5);
                }
            })();
        }

        /**
         * @param {String} mode including|excluding|both
         * @param {Object} [priceFormat]
         */
        function configure(mode, priceFormat) {
            window.checkoutConfig = {
                reviewItemPriceDisplayMode: mode,
                priceFormat: priceFormat || usFormat
            };
        }

        beforeEach(function (done) {
            injector = new Squire();
            originalCheckoutConfig = window.checkoutConfig;
            ajaxRequests = [];
            spyOn($, 'ajax').and.callFake(function (options) {
                ajaxRequests.push(options);
            });
            injector.mock({
                'jquery': $,
                'Magento_Checkout/js/model/quote': quote
            });
            injector.require(['Magento_Checkout/js/cart/ensure-subtotal-sync'], function (instance) {
                ensureSubtotalSync = instance;
                done();
            });
        });

        afterEach(function () {
            injector.remove();

            $('#ensure-subtotal-sync-fixture').remove();
            $('body').removeData('cart-synced');
            totals = ko.observable(null);
            window.checkoutConfig = originalCheckoutConfig;
        });

        describe('when the rows match the subtotal', function () {
            it('does not reload with prices and subtotal including tax', function (done) {
                configure('including');
                totals({
                    subtotal: 100,
                    'subtotal_incl_tax': 119
                });
                render([row('$119.00', null)], '$119.00');

                init(function () {
                    expect($.ajax).not.toHaveBeenCalled();
                    done();
                });
            });

            it('does not reload with prices and subtotal excluding tax', function (done) {
                configure('excluding');
                totals({
                    subtotal: 100,
                    'subtotal_incl_tax': 119
                });
                render([row(null, '$60.00'), row(null, '$40.00')], '$100.00');

                init(function () {
                    expect($.ajax).not.toHaveBeenCalled();
                    done();
                });
            });

            it('compares the excluding-tax prices when both are displayed', function (done) {
                configure('both');
                totals({
                    subtotal: 100,
                    'subtotal_incl_tax': 119
                });
                render([row('$119.00', '$100.00')], '$100.00');

                init(function () {
                    expect($.ajax).not.toHaveBeenCalled();
                    done();
                });
            });

            it('parses prices in the store format', function (done) {
                configure('including', euFormat);
                totals({
                    subtotal: 1037.45,
                    'subtotal_incl_tax': 1234.56
                });
                render([row('600,00 €', null), row('634,56 €', null)], '1.234,56 €');

                init(function () {
                    expect($.ajax).not.toHaveBeenCalled();
                    done();
                });
            });

            it('parses any space as a space group symbol', function (done) {
                configure('excluding', frChFormat);
                totals({
                    subtotal: 1234.56
                });
                render([row(null, '1\u00a0000,00 €'), row(null, '234,56 €')], '1\u202f234,56 €');

                init(function () {
                    expect($.ajax).not.toHaveBeenCalled();
                    done();
                });
            });

            it('parses prices without decimals', function (done) {
                configure('excluding', $.extend({}, usFormat, {
                    pattern: '¥%s',
                    requiredPrecision: 0,
                    precision: 0
                }));
                totals({
                    subtotal: 1500,
                    'subtotal_incl_tax': 1650
                });
                render([row(null, '¥1,000'), row(null, '¥500')], '¥1,500');

                init(function () {
                    expect($.ajax).not.toHaveBeenCalled();
                    done();
                });
            });
            it('reads displayed decimals even if the format has no precision', function (done) {
                configure('excluding', $.extend({}, usFormat, {
                    pattern: '¥%s',
                    requiredPrecision: 0,
                    precision: 0
                }));
                totals({
                    subtotal: 1500
                });
                render([row(null, '¥1,000.00'), row(null, '¥500.00')], '¥1,500.00');

                init(function () {
                    expect($.ajax).not.toHaveBeenCalled();
                    done();
                });
            });

            it('sums three-decimal prices without rounding each row', function (done) {
                configure('excluding', kwdFormat);
                totals({
                    subtotal: 2.47
                });
                render([row(null, '1.235 KWD'), row(null, '1.235 KWD')], '2.470 KWD');

                init(function () {
                    expect($.ajax).not.toHaveBeenCalled();
                    done();
                });
            });
        });

        describe('when the rows cannot represent the subtotal', function () {
            it('does not reload a paginated cart', function (done) {
                configure('excluding');
                totals({
                    subtotal: 100
                });
                render([row(null, '$60.00')], '$100.00', true);

                init(function () {
                    expect($.ajax).not.toHaveBeenCalled();
                    done();
                });
            });

            it('does not reload when a row has no price in the displayed mode', function (done) {
                configure('excluding');
                totals({
                    subtotal: 100
                });
                render([row(null, '$60.00'), row(null, null)], '$100.00');

                init(function () {
                    expect($.ajax).not.toHaveBeenCalled();
                    done();
                });
            });

            it('does not reload when rows use another decimal separator than the format', function (done) {
                // fr_CH: priceFormat has ICU's decimal separator, PHP renders the monetary one.
                configure('excluding', frChFormat);
                totals({
                    subtotal: 1234.56
                });
                render([row(null, '600.00 €'), row(null, '634.56 €')], '1\u202f234,56 €');

                init(function () {
                    expect($.ajax).not.toHaveBeenCalled();
                    done();
                });
            });

            it('does not read a decimal point as a group symbol', function (done) {
                configure('excluding', euFormat);
                totals({
                    subtotal: 100
                });
                render([row(null, '60.00 €'), row(null, '40.00 €')], '100,00 €');

                init(function () {
                    expect($.ajax).not.toHaveBeenCalled();
                    done();
                });
            });

            it('does nothing without checkoutConfig', function (done) {
                window.checkoutConfig = undefined;
                totals({
                    subtotal: 100
                });
                render([row(null, '$60.00')], '$100.00');

                ensureSubtotalSync({}, document.getElementById('form-validate'));

                setTimeout(function () {
                    expect(totals.getSubscriptionsCount()).toBe(0);
                    expect($.ajax).not.toHaveBeenCalled();
                    done();
                }, 50);
            });
        });

        describe('when a quantity has unsaved edits', function () {
            it('keeps the edit when new totals disagree with the rows', function (done) {
                configure('including', euFormat);
                totals({
                    subtotal: 1037.45,
                    'subtotal_incl_tax': 1469.13
                });
                render([row('714,00 €', null, 1), row('755,13 €', null, 1)], '1.469,13 €');

                init(function () {
                    expect($.ajax).not.toHaveBeenCalled();

                    $('#form-validate [data-role="cart-item-qty"]').first().val('3');
                    totals({
                        subtotal: 1037.45,
                        'subtotal_incl_tax': 1234.56
                    });

                    expect($.ajax).not.toHaveBeenCalled();
                    expect($('#form-validate [data-role="cart-item-qty"]').first().val()).toBe('3');
                    expect($('body').data('cart-synced')).toBeFalsy();
                    done();
                });
            });

            it('keeps an edit made while the reload is in flight', function (done) {
                configure('excluding');
                totals({
                    subtotal: 100
                });
                render([row(null, '$90.00', 1)], '$100.00');

                init(function () {
                    expect($.ajax).toHaveBeenCalledTimes(1);

                    $('#form-validate [data-role="cart-item-qty"]').val('3');
                    ajaxRequests[0].success(
                        '<div><form id="form-validate"><table id="shopping-cart-table">' +
                        row(null, '$100.00', 1) + '</table></form></div>'
                    );
                    ajaxRequests[0].complete();

                    expect($('#form-validate [data-role="cart-item-qty"]').val()).toBe('3');
                    expect($('#form-validate .price').text()).toBe('$90.00');
                    expect($('body').data('cart-synced')).toBe(false);
                    done();
                });
            });
        });

        describe('when an item\'s gift options form is open', function () {
            /**
             * Item gift options as Magento_GiftMessage renders them in the row's actions.
             *
             * @param {String} state form|summary|closed
             * @returns {String}
             */
            function giftOptions(state) {
                return '<tbody class="cart item"><tr class="item-actions"><td>' +
                    '<div class="gift-content' + (state === 'closed' ? '' : ' _active') + '">' +
                    (state === 'summary' ? '<div class="gift-summary"></div>' :
                        '<div class="gift-options"><textarea class="input-text"></textarea></div>') +
                    '</div></td></tr></tbody>';
            }

            /**
             * @param {String} state
             */
            function renderWithGiftOptions(state) {
                render([row(null, '$90.00', 1)], '$100.00');
                $('#shopping-cart-table tbody.cart.item').first().append(
                    $(giftOptions(state)).find('tr')
                );
            }

            it('does not reload while the form is open', function (done) {
                configure('excluding');
                totals({
                    subtotal: 100
                });
                renderWithGiftOptions('form');

                init(function () {
                    expect($.ajax).not.toHaveBeenCalled();
                    expect($('body').data('cart-synced')).toBeFalsy();
                    done();
                });
            });

            it('reloads while only the saved summary is shown', function (done) {
                configure('excluding');
                totals({
                    subtotal: 100
                });
                renderWithGiftOptions('summary');

                init(function () {
                    expect($.ajax).toHaveBeenCalledTimes(1);
                    done();
                });
            });

            it('keeps a form opened while the reload is in flight', function (done) {
                configure('excluding');
                totals({
                    subtotal: 100
                });
                renderWithGiftOptions('closed');

                init(function () {
                    expect($.ajax).toHaveBeenCalledTimes(1);

                    $('#form-validate .gift-content').addClass('_active');
                    $('#form-validate .gift-options textarea').val('Happy birthday');
                    ajaxRequests[0].success(
                        '<div><form id="form-validate"><table id="shopping-cart-table">' +
                        row(null, '$100.00', 1) + '</table></form></div>'
                    );
                    ajaxRequests[0].complete();

                    expect($('#form-validate .gift-options textarea').val()).toBe('Happy birthday');
                    expect($('body').data('cart-synced')).toBe(false);
                    done();
                });
            });
        });

        describe('when the rows disagree with the subtotal', function () {
            it('sends exactly one reload per page', function (done) {
                configure('excluding');
                totals({
                    subtotal: 100
                });
                render([row(null, '$90.00')], '$100.00');

                init(function () {
                    totals({
                        subtotal: 101
                    });
                    totals({
                        subtotal: 102
                    });
                    ensureSubtotalSync({}, document.getElementById('form-validate'));

                    setTimeout(function () {
                        expect($.ajax).toHaveBeenCalledTimes(1);
                        expect(ajaxRequests[0].type).toBe('GET');
                        expect(ajaxRequests[0].data).toEqual({
                            ajax: 1
                        });
                        done();
                    }, 50);
                });
            });

            it('replaces the cart form with the reloaded one', function (done) {
                var contentUpdated = jasmine.createSpy('contentUpdated');

                configure('excluding');
                totals({
                    subtotal: 100
                });
                render([row(null, '$90.00')], '$100.00');

                init(function () {
                    expect($.ajax).toHaveBeenCalledTimes(1);

                    $('body').on('contentUpdated.ensureSubtotalSyncTest', contentUpdated);
                    ajaxRequests[0].success(
                        '<div><form id="form-validate"><table id="shopping-cart-table">' +
                        row(null, '$100.00') + '</table></form></div>'
                    );
                    ajaxRequests[0].complete();
                    $('body').off('.ensureSubtotalSyncTest');

                    expect($('#form-validate .price').text()).toBe('$100.00');
                    expect(contentUpdated).toHaveBeenCalled();
                    expect($('body').data('cart-synced')).toBe(true);
                    done();
                });
            });

            it('detects a mismatch in the third decimal', function (done) {
                configure('excluding', kwdFormat);
                totals({
                    subtotal: 2.471
                });
                render([row(null, '1.235 KWD'), row(null, '1.235 KWD')], '2.471 KWD');

                init(function () {
                    expect($.ajax).toHaveBeenCalledTimes(1);
                    done();
                });
            });

            it('allows another reload after a failed one', function (done) {
                configure('excluding');
                totals({
                    subtotal: 100
                });
                render([row(null, '$90.00')], '$100.00');

                init(function () {
                    expect($.ajax).toHaveBeenCalledTimes(1);

                    ajaxRequests[0].error();
                    ajaxRequests[0].complete();
                    totals({
                        subtotal: 100
                    });

                    expect($.ajax).toHaveBeenCalledTimes(2);
                    done();
                });
            });
        });
    });
});
