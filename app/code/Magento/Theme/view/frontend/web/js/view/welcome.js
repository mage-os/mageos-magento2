/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */

define(['uiComponent', 'ko'], function (Component, ko) {
    'use strict';

    // Magento_Customer maps this component to its personalized greeting when installed.
    return Component.extend({
        initialize: function () {
            this._super();
            this.customer = ko.observable({});

            return this;
        }
    });
});
