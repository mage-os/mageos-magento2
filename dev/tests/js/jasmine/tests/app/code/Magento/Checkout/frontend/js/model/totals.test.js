/**
 * Copyright 2021 Adobe
 * All Rights Reserved.
 */

/* eslint-disable max-nested-callbacks */
/*jscs:disable jsDoc*/
define([
    'squire', 'jquery', 'ko'
], function (Squire, $, ko) {
    'use strict';

    var injector,
        cartData = {
            'subtotalAmount': 10
        },
        cart = ko.observable(cartData),
        cartDataTwo = {
            'subtotalAmount': NaN
        },
        cartTwo = ko.observable(cartDataTwo),
        mocks = {
            'Magento_Checkout/js/model/quote': {
                totals: ko.observable({
                    'subtotal': 4
                })
            },
            'Magento_Customer/js/customer-data': {
                get: function () {
                    return cart;
                },
                reload: jasmine.createSpy(),
                getInitCustomerData: function () {}
            }
        },
        mocksTwo = {
            'Magento_Checkout/js/model/quote': {
                totals: ko.observable({
                    'subtotal': 10
                })
            },
            'Magento_Customer/js/customer-data': {
                get: function () {
                    return cartTwo;
                },
                reload: jasmine.createSpy(),
                getInitCustomerData: function () {}
            }
        };

    /**
     * Mocks for a quote with the given totals and a cart section with the given subtotalAmount.
     *
     * @param {Object} totals
     * @param {Number} subtotalAmount
     * @return {Object}
     */
    function createMocks(totals, subtotalAmount) {
        var section = ko.observable({
            'subtotalAmount': subtotalAmount
        });

        return {
            'Magento_Checkout/js/model/quote': {
                totals: ko.observable(totals)
            },
            'Magento_Customer/js/customer-data': {
                get: function () {
                    return section;
                },
                reload: jasmine.createSpy(),
                getInitCustomerData: function () {}
            }
        };
    }

    describe('Magento_Checkout/js/model/totals', function () {
        var checkoutConfig;

        beforeEach(function () {
            // A removed injector keeps its modules cached, so each spec needs its own.
            injector = new Squire();
            checkoutConfig = window.checkoutConfig;
        });

        afterEach(function () {
            window.checkoutConfig = checkoutConfig;
            injector.clean();
            injector.remove();
        });

        describe('Test that customer data is reloaded when quote and cart subtotals are different', function () {
            beforeEach(function (done) {
                injector.mock(mocks);
                injector.require(['Magento_Checkout/js/model/totals'], function () {
                    done();
                });
            });
            it('Test that customer data is reloaded when quote subtotal and cart subtotal are different', function () {
                expect(mocks['Magento_Checkout/js/model/quote'].totals().subtotal).toBe(4);
                expect(cart().subtotalAmount).toBe(10);
                expect(mocks['Magento_Customer/js/customer-data'].reload).toHaveBeenCalled();
            });
        });

        describe('Test that customer data is not reloaded when cart subtotal is NaN', function () {
            beforeEach(function (done) {
                injector.mock(mocksTwo);
                injector.require(['Magento_Checkout/js/model/totals'], function () {
                    done();
                });
            });
            it('Test that customer data is not reloaded when cart subtotal is NaN', function () {
                expect(mocksTwo['Magento_Checkout/js/model/quote'].totals().subtotal).toBe(10);
                expect(cartTwo().subtotalAmount).toBeNaN();
                expect(mocksTwo['Magento_Customer/js/customer-data'].reload).not.toHaveBeenCalled();
            });
        });

        describe('Test the cart section reload by the subtotal display mode', function () {
            var cases = {
                'not reloaded when cart subtotal matches the subtotal incl. tax in mode including': {
                    displayMode: 'including',
                    totals: {'subtotal': 10, 'subtotal_incl_tax': 10.7},
                    subtotalAmount: 10.7,
                    reloaded: false
                },
                'not reloaded when cart subtotal matches the subtotal incl. tax in mode both': {
                    displayMode: 'both',
                    totals: {'subtotal': 10, 'subtotal_incl_tax': 10.7},
                    subtotalAmount: 10.7,
                    reloaded: false
                },
                'not reloaded when cart subtotal matches the subtotal excl. tax in mode excluding': {
                    displayMode: 'excluding',
                    totals: {'subtotal': 10, 'subtotal_incl_tax': 10.7},
                    subtotalAmount: 10,
                    reloaded: false
                },
                'reloaded when cart subtotal matches the subtotal excl. tax in mode including': {
                    displayMode: 'including',
                    totals: {'subtotal': 10, 'subtotal_incl_tax': 10.7},
                    subtotalAmount: 10,
                    reloaded: true
                },
                // Six items cached at 20 excl. tax, five left at 20 + 20% tax: the stale amount excl. tax
                // equals the current amount incl. tax.
                'reloaded when a stale cart subtotal equals the subtotal incl. tax in mode excluding': {
                    displayMode: 'excluding',
                    totals: {'subtotal': 100, 'subtotal_incl_tax': 120},
                    subtotalAmount: 120,
                    reloaded: true
                },
                'not reloaded when cart subtotal equals the subtotal incl. tax of 120 in mode including': {
                    displayMode: 'including',
                    totals: {'subtotal': 100, 'subtotal_incl_tax': 120},
                    subtotalAmount: 120,
                    reloaded: false
                },
                'not reloaded when cart subtotal equals the subtotal incl. tax of 120 in mode both': {
                    displayMode: 'both',
                    totals: {'subtotal': 100, 'subtotal_incl_tax': 120},
                    subtotalAmount: 120,
                    reloaded: false
                },
                'compared with the subtotal excl. tax when the quote has no subtotal incl. tax': {
                    displayMode: 'including',
                    totals: {'subtotal': 10},
                    subtotalAmount: 10,
                    reloaded: false
                },
                'compared with the subtotal excl. tax when no display mode is configured': {
                    displayMode: undefined,
                    totals: {'subtotal': 10, 'subtotal_incl_tax': 10.7},
                    subtotalAmount: 10.7,
                    reloaded: true
                },
                'not reloaded when cart subtotal differs from a collected subtotal only by float noise': {
                    displayMode: 'excluding',
                    totals: {'subtotal': 10.1 + 20.2, 'subtotal_incl_tax': 32.42},
                    subtotalAmount: 30.3,
                    reloaded: false
                },
                'reloaded when cart subtotal differs from the subtotal incl. tax by a cent': {
                    displayMode: 'including',
                    totals: {'subtotal': 10, 'subtotal_incl_tax': 10.7},
                    subtotalAmount: 10.71,
                    reloaded: true
                }
            };

            Object.keys(cases).forEach(function (name) {
                describe(name, function () {
                    var data = cases[name],
                        caseMocks = createMocks(data.totals, data.subtotalAmount);

                    beforeEach(function (done) {
                        window.checkoutConfig = {
                            reviewTotalsDisplayMode: data.displayMode
                        };
                        injector.mock(caseMocks);
                        injector.require(['Magento_Checkout/js/model/totals'], function () {
                            done();
                        });
                    });

                    it('Test that customer data is ' + name, function () {
                        expect(caseMocks['Magento_Customer/js/customer-data'].reload.calls.count())
                            .toBe(data.reloaded ? 1 : 0);
                    });
                });
            });
        });
    });
});

