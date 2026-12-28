/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
define([
    'squire',
    'jquery'
], function (Squire, $) {
    'use strict';

    describe('Transparent payment callback', function () {
        var injector, callback, messages, loader, placeOrder, redirect, submission;

        beforeEach(function (done) {
            injector = new Squire();
            submission = $.Deferred();
            messages = jasmine.createSpyObj('messages', ['addErrorMessage']);
            loader = jasmine.createSpyObj('loader', ['stopLoader']);
            redirect = jasmine.createSpyObj('redirect', ['execute']);
            placeOrder = jasmine.createSpy('placeOrder').and.returnValue(submission);
            injector.mock({
                'Magento_Ui/js/model/messageList': messages,
                'mage/translate': function (message) {
                    return message;
                },
                'Magento_Checkout/js/model/full-screen-loader': loader,
                'Magento_Checkout/js/model/quote': {
                    paymentMethod: function () {
                        return {method: 'test'};
                    }
                },
                'Magento_Checkout/js/action/place-order': placeOrder,
                'Magento_Checkout/js/action/redirect-on-success': redirect
            });
            injector.require(['Magento_Checkout/js/transparent-callback'], function (handler) {
                callback = handler;
                done();
            });
        });

        afterEach(function () {
            injector.clean();
            injector.remove();
        });

        it('redirects only after successful order placement', function (done) {
            redirect.execute.and.callFake(done);
            callback.complete();
            expect(placeOrder).toHaveBeenCalledWith({method: 'test'});
            expect(redirect.execute).not.toHaveBeenCalled();
            submission.resolve();
        });

        it('stops the loader when placement fails', function (done) {
            loader.stopLoader.and.callFake(function () {
                expect(redirect.execute).not.toHaveBeenCalled();
                done();
            });
            callback.complete();
            expect(loader.stopLoader).not.toHaveBeenCalled();
            submission.reject();
        });

        it('does not place an order after a gateway error', function () {
            callback.error('Declined');
            expect(messages.addErrorMessage).toHaveBeenCalledWith({message: 'Declined'});
            expect(loader.stopLoader).toHaveBeenCalled();
            expect(placeOrder).not.toHaveBeenCalled();
        });
    });
});
