/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */

define([
    'Magento_Ui/js/form/element/ui-select',
    'mage/translate'
], function (Select, $t) {
    'use strict';

    return Select.extend({
        defaults: {
            optgroupTmpl: 'Magento_Catalog/grid/filters/category-group',
            chipsEnabled: false
        },

        /** @inheritdoc */
        getItemsPlaceholder: function (count) {
            return $t('Matching categories (%1)').replace('%1', count);
        },

        /**
         * Allow Tab to reach the branch buttons before closing the menu.
         *
         * @inheritdoc
         */
        keydownSwitcher: function (data, event) {
            return this.isTabKey(event) || this._super(data, event);
        },

        /** @inheritdoc */
        onFocusOut: function (data, event) {
            if (event.relatedTarget && !event.currentTarget.contains(event.relatedTarget)) {
                this.listVisible(false);
            }
            this._super();
        },

        /**
         * Let the button handle activation without toggling a row or submitting the grid filters.
         *
         * @param {Object} data
         * @param {KeyboardEvent} event
         * @returns {Boolean}
         */
        onBranchKey: function (data, event) {
            if (event.key === 'Enter' || event.key === ' ') {
                event.stopPropagation();
            }

            return true;
        },

        /**
         * Update a category and all its descendants in a single change.
         *
         * @param {Object} category
         * @param {Boolean} select
         */
        selectBranch: function (category, select) {
            var selected = new Set(this.value());

            function visit(option) {
                if (select) {
                    selected.add(option.value);
                } else {
                    selected.delete(option.value);
                }
                if (option.optgroup) {
                    option.optgroup.forEach(visit);
                }
            }

            visit(category);
            this.value(Array.from(selected));
        },

        /**
         * Keep large selections from filling the active filters bar.
         *
         * @returns {String}
         */
        getPreview: function () {
            return this.value().length > 3 ? this.setCaption() : this._super();
        }
    });
});
