/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */

/* eslint max-nested-callbacks: 0 */

define(['squire', 'underscore'], function (Squire, _) {
    'use strict';

    var injector = new Squire(),
        provider = {},
        mocks = {
            'Magento_Ui/js/core/renderer/layout': jasmine.createSpy(),
            'Magento_Ui/js/lib/core/collection': {
                extend: function (child) {
                    var uiCollection = function () {
                        _.extend(this, child.defaults);
                    };

                    _.extend(uiCollection.prototype, child);

                    return uiCollection;
                }
            },
            'Magento_Ui/js/lib/registry/registry': {
                get: function (query, callback) {
                    callback(provider);

                    return provider;
                }
            }
        },
        model;

    beforeEach(function (done) {
        injector.mock(mocks);
        injector.require(['Magento_Ui/js/grid/listing'], function (Constr) {
            model = new Constr();
            model.provider = 'listing.listing_data_source';
            model.onDataReloaded = jasmine.createSpy();
            done();
        });
    });

    afterEach(function () {
        try {
            injector.clean();
            injector.remove();
        } catch (e) {}
    });

    describe('Magento_Ui/js/grid/listing', function () {
        describe('"initLoader" method', function () {
            it('Hides the loader when the provider has already loaded its data.', function () {
                provider.firstLoad = false;

                expect(model.initLoader()).toBe(model);
                expect(model.onDataReloaded).toHaveBeenCalled();
            });

            it('Keeps the loader while the first load is still in progress.', function () {
                provider.firstLoad = true;

                expect(model.initLoader()).toBe(model);
                expect(model.onDataReloaded).not.toHaveBeenCalled();
            });
        });
    });
});
