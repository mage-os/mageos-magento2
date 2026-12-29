/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */

define([
    'Magento_Ui/js/grid/filters/filters'
], function (Filters) {
    'use strict';

    return Filters.extend({
        defaults: {
            exports: {
                applied: 'setRequestFilters',
                requestFilters: '${ $.provider }:params.filters'
            }
        },

        /**
         * Send one input for the entire branch to stay within PHP's max_input_vars.
         * The picker and saved views still need the array of selected IDs.
         *
         * @param {Object} filters
         */
        setRequestFilters: function (filters) {
            var params = Object.assign({}, filters);

            if (Array.isArray(params.category_id)) {
                params.category_id = params.category_id.join(',');
            }

            this.set('requestFilters', params);
        }
    });
});
