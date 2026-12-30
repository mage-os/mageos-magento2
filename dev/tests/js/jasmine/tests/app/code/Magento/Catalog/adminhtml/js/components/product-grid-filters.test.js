/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */

define([
    'Magento_Catalog/js/components/product-grid-filters',
    'uiElement',
    'uiRegistry'
], function (Filters, Element, registry) {
    'use strict';

    describe('Magento_Catalog/js/components/product-grid-filters', function () {
        var filters, provider;

        beforeEach(function () {
            provider = new Element({name: 'productGridTestProvider'});
            registry.set(provider.name, provider);
            spyOn(Filters.prototype, 'initChips').and.callFake(function () {
                return this;
            });
            filters = new Filters({
                name: 'productGridTestFilters',
                provider: provider.name
            });
        });

        afterEach(function () {
            registry.remove(provider.name);
        });

        it('sends a large branch in one field and keeps the selected IDs for bookmarks', function () {
            var ids = Array.from({length: 1002}, function (value, index) {
                return String(index + 1);
            });

            filters.set('filters', {category_id: ids, sku: 'bag'});
            filters.apply();

            expect(provider.get('params.filters')).toEqual({category_id: ids.join(','), sku: 'bag'});
            expect(filters.applied.category_id).toEqual(ids);
            expect(filters.filters.category_id).toEqual(ids);
        });

        it('exports a restored selection and removes it when cleared', function () {
            filters.set('applied', {category_id: ['3', '5'], store_id: '1'});
            expect(provider.get('params.filters.category_id')).toBe('3,5');

            filters.set('applied', {store_id: '1'});
            expect(provider.get('params.filters')).toEqual({store_id: '1'});
        });
    });
});
