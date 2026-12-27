/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */

define([
    'Magento_Theme/js/view/welcome',
    'Magento_Theme/js/view/messages',
    'Magento_Theme/js/model/message-storage'
], function (Welcome, Messages, storage) {
    'use strict';

    describe('Storefront without customer sections', function () {
        it('provides a guest for the header binding', function () {
            var welcome = new Welcome();

            expect(welcome.customer().fullname).toBeUndefined();
        });

        it('observes and clears messages after rendering', function () {
            var component = new Messages(),
                message = {type: 'success', text: 'Saved'};

            storage.set('messages', {messages: [message]});
            expect(component.messages().messages).toEqual([message]);
            component.purgeMessages();
            expect(component.messages()).toEqual({});
        });
    });
});
