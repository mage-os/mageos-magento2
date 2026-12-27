/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */

define(['ko'], function (ko) {
    'use strict';

    // Keep messages local when Magento_Customer does not supply its section storage.
    var messages = ko.observable({});

    return {
        get: function () {
            return messages;
        },
        set: function (section, value) {
            messages(value);
        }
    };
});
