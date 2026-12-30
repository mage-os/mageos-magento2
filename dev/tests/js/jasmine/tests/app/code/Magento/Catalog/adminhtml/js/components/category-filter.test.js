/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */

define([
    'Magento_Catalog/js/components/category-filter'
], function (CategoryFilter) {
    'use strict';

    describe('Magento_Catalog/js/components/category-filter', function () {
        var filter, branch;

        beforeEach(function () {
            branch = {
                label: 'Outdoor',
                value: '1',
                optgroup: [{
                    label: 'Bags',
                    value: '2',
                    optgroup: [{label: 'Backpacks', value: '3'}]
                }]
            };
            filter = new CategoryFilter({
                name: 'categoryFilter',
                dataScope: 'category_id',
                provider: 'filters',
                options: [branch, {label: 'Footwear', value: '4'}]
            });
        });

        it('selects the parent and descendants once and preserves other selections', function () {
            filter.value(['2', '4']);
            filter.selectBranch(branch, true);
            filter.selectBranch(branch, true);

            expect(filter.value().slice().sort()).toEqual(['1', '2', '3', '4']);
            expect(filter.getPreview()).toEqual(filter.setCaption());
        });

        it('clears only the given branch', function () {
            filter.value(['1', '2', '3', '4']);
            filter.selectBranch(branch.optgroup[0], false);

            expect(filter.value()).toEqual(['1', '4']);
            expect(filter.getPreview()).toEqual('Outdoor, Footwear');
        });

        it('lets the focused button handle Enter without applying the grid filters', function () {
            var event = new KeyboardEvent('keydown', {key: 'Enter'});

            spyOn(event, 'stopPropagation');
            expect(filter.onBranchKey(branch, event)).toBe(true);
            expect(event.stopPropagation).toHaveBeenCalled();
        });
    });
});
