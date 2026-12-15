/**
 * Copyright 2017 Adobe
 * All Rights Reserved.
 */
define([
    'uiClass',
    'Magento_Customer/js/customer-data/storage-validity'
], function (Element, storageValidity) {
    'use strict';

    return Element.extend({

        defaults: {
            scopeConfig: {}
        },

        /**
         * Takes website id from current customer data and compare it with current website id
         * If customer belongs to another scope, we need to invalidate current section
         *
         * @param {Object} customerData
         */
        process: function (customerData) {
            var customer = customerData.get('customer');

            if (this.scopeConfig && storageValidity.isOtherWebsite(customer(), this.scopeConfig.websiteId)) {
                customerData.reload(['customer']);
            }
        }
    });
});
