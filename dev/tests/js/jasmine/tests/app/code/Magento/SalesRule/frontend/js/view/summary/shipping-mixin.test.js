/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
define([
    'squire',
    'uiClass'
], function (Squire, Component) {
    'use strict';

    describe('Shipping summary coupon', function () {
        var injector, shipping, summary, totals, discount;

        beforeEach(function (done) {
            injector = new Squire();
            totals = null;
            discount = jasmine.createSpyObj('discount', ['isDisplayed']);
            injector.mock({
                'Magento_Checkout/js/view/summary/abstract-total': Component,
                'Magento_Checkout/js/model/quote': {
                    isVirtual: function () {
                        return false;
                    },
                    getTotals: function () {
                        return function () {
                            return totals;
                        };
                    }
                },
                'Magento_SalesRule/js/view/summary/discount': function () {
                    return discount;
                }
            });
            injector.require([
                'Magento_Checkout/js/view/summary/shipping',
                'Magento_SalesRule/js/view/summary/shipping-mixin'
            ], function (Shipping, mixin) {
                shipping = Shipping.prototype;
                summary = mixin(Shipping).prototype;
                done();
            });
        });

        afterEach(function () {
            injector.clean();
            injector.remove();
        });

        it('handles incomplete totals without loading a discount renderer', function () {
            expect(summary.getCouponDescription()).toBe('');
            totals = {};
            expect(summary.getCouponDescription()).toBe('');
            expect(discount.isDisplayed).not.toHaveBeenCalled();
        });

        it('can show a coupon without SalesRule', function () {
            totals = {'coupon_code': '0'};
            expect(shipping.getCouponDescription()).toBe('(0)');
            expect(discount.isDisplayed).not.toHaveBeenCalled();
        });

        it('hides the coupon only when the discount row already shows it', function () {
            totals = {'coupon_code': 'PROMO'};
            discount.isDisplayed.and.returnValue(false);
            expect(summary.getCouponDescription()).toBe('(PROMO)');
            discount.isDisplayed.and.returnValue(true);
            expect(summary.getCouponDescription()).toBe('');
        });
    });
});
