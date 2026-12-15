/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */

/* eslint max-nested-callbacks: 0 */
define([
    'Magento_Customer/js/customer-data/storage-validity'
], function (validity) {
    'use strict';

    /**
     * @param {Object} values - {local: {key: value}, cookie: {key: value}}
     * @return {Function}
     */
    function reader(values) {
        return function (storage, key) {
            const value = (values[storage] || {})[key];

            return value === undefined ? null : value;
        };
    }

    /**
     * @param {Object} overrides
     * @return {Object}
     */
    function validCache(overrides) {
        const values = {
            local: {
                'mage-cache-timeout': new Date(Date.now() + 3600000).toISOString(),
                'mage-customer-login': 1
            },
            cookie: {
                'mage-cache-sessid': true
            }
        };

        Object.keys(overrides || {}).forEach(function (storage) {
            Object.keys(overrides[storage]).forEach(function (key) {
                values[storage][key] = overrides[storage][key];
            });
        });

        return values;
    }

    /**
     * @param {String} customerShare
     * @param {Object} [extra]
     * @return {Object} customer-data.js settings of a page rendered for a logged-in customer
     */
    function loggedIn(customerShare, extra) {
        const options = {
            isLoggedIn: '1',
            customerShare: customerShare,
            expirableSectionNames: ['cart'],
            expirableSectionLifetime: 60
        };

        Object.keys(extra || {}).forEach(function (key) {
            options[key] = extra[key];
        });

        return options;
    }

    /**
     * @param {Object} sections
     * @param {Object} [overrides]
     * @return {Object}
     */
    function withSections(sections, overrides) {
        const values = validCache(overrides);

        values.local['mage-cache-storage'] = sections;

        return values;
    }

    /**
     * @param {String} name
     */
    function expireCookie(name) {
        document.cookie = name + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
    }

    describe('Magento_Customer/js/customer-data/storage-validity', function () {
        describe('"getLoginStorage" method', function () {
            it('Keeps the login flag in a cookie when accounts are shared globally', function () {
                expect(validity.getLoginStorage('0')).toBe('cookie');
            });

            it('Keeps the login flag in localStorage when accounts are shared per website', function () {
                expect(validity.getLoginStorage('1')).toBe('local');
                expect(validity.getLoginStorage(undefined)).toBe('local');
            });
        });

        describe('"isTimedOut" method', function () {
            it('Treats a future timeout as not passed', function () {
                expect(validity.isTimedOut(new Date(Date.now() + 60000).toISOString())).toBe(false);
            });

            it('Treats a past or missing timeout as passed', function () {
                expect(validity.isTimedOut(new Date(Date.now() - 60000).toISOString())).toBe(true);
                expect(validity.isTimedOut(null)).toBe(true);
            });
        });

        describe('"isSessionClosed" method', function () {
            it('Treats a missing session cookie as a closed session', function () {
                expect(validity.isSessionClosed(null)).toBe(true);
                expect(validity.isSessionClosed(undefined)).toBe(true);
                expect(validity.isSessionClosed(true)).toBe(false);
            });
        });

        describe('"isLoginChanged" method', function () {
            it('Reports a different stored flag as a change', function () {
                expect(validity.isLoginChanged(0, 1)).toBe(true);
                expect(validity.isLoginChanged(1, 0)).toBe(true);
            });

            it('Does not report an equal or unset flag as a change', function () {
                expect(validity.isLoginChanged(1, 1)).toBe(false);
                expect(validity.isLoginChanged(null, 1)).toBe(false);
                expect(validity.isLoginChanged(undefined, 1)).toBe(false);
            });
        });

        describe('"isOtherWebsite" method', function () {
            it('Reports a customer of another website', function () {
                expect(validity.isOtherWebsite({websiteId: 2}, 1)).toBe(true);
                expect(validity.isOtherWebsite({websiteId: '2'}, '1')).toBe(true);
            });

            it('Accepts a customer of this website, of website 0 or without one', function () {
                expect(validity.isOtherWebsite({websiteId: 1}, '1')).toBe(false);
                expect(validity.isOtherWebsite({websiteId: 0}, 1)).toBe(false);
                expect(validity.isOtherWebsite({}, 1)).toBe(false);
                expect(validity.isOtherWebsite(null, 1)).toBe(false);
            });
        });

        describe('"isCacheValid" method', function () {
            it('Accepts a cache of the same logged-in session', function () {
                expect(validity.isCacheValid(reader(validCache()), loggedIn('1'))).toBe(true);
            });

            it('Rejects a timed out cache', function () {
                const values = validCache({local: {'mage-cache-timeout': new Date(0).toISOString()}});

                expect(validity.isCacheValid(reader(values), loggedIn('1'))).toBe(false);
            });

            it('Rejects a cache without the session cookie', function () {
                const values = validCache({cookie: {'mage-cache-sessid': null}});

                expect(validity.isCacheValid(reader(values), loggedIn('1'))).toBe(false);
            });

            it('Rejects a cache filled while logged out', function () {
                const values = validCache({local: {'mage-customer-login': 0}});

                expect(validity.isCacheValid(reader(values), loggedIn('1'))).toBe(false);
            });

            it('Reads the login flag from the cookie when accounts are shared globally', function () {
                const values = validCache({cookie: {'mage-customer-login': 0}});

                expect(validity.isCacheValid(reader(values), loggedIn('1'))).toBe(true);
                expect(validity.isCacheValid(reader(values), loggedIn('0'))).toBe(false);
            });
        });

        describe('"isSectionExpired" method', function () {
            it('Expires a section once its lifetime has passed', function () {
                expect(validity.isSectionExpired({'data_id': 1000}, 60, 1000 + 3600)).toBe(true);
                expect(validity.isSectionExpired({'data_id': 1000}, 60, 1000 + 3599)).toBe(false);
            });

            it('Does not expire a missing section', function () {
                expect(validity.isSectionExpired(undefined, 60, 5000)).toBe(false);
                expect(validity.isSectionExpired(null, 60, 5000)).toBe(false);
            });
        });

        describe('"isSectionOutdated" method', function () {
            it('Reports a missing section or another version as outdated', function () {
                expect(validity.isSectionOutdated(undefined, 5)).toBe(true);
                expect(validity.isSectionOutdated({'data_id': 4}, 5)).toBe(true);
            });

            it('Accepts the version the server last sent', function () {
                expect(validity.isSectionOutdated({'data_id': 5}, 5)).toBe(false);
            });
        });

        describe('"getSection" method', function () {
            const now = Math.floor(Date.now() / 1000),
                customer = {fullname: 'Ann', 'data_id': now},
                cart = {'summary_count': 2, 'data_id': now};

            it('Returns a section customer-data.js will show as stored', function () {
                const values = withSections({customer: customer, cart: cart}, {
                    cookie: {'section_data_ids': {customer: now, cart: now}}
                });

                expect(validity.getSection(reader(values), 'customer', loggedIn('1'))).toEqual(customer);
                expect(validity.getSection(reader(values), 'cart', loggedIn('1'))).toEqual(cart);
            });

            it('Returns a section the cookie has no version for', function () {
                expect(validity.getSection(reader(withSections({customer: customer})), 'customer', loggedIn('1')))
                    .toEqual(customer);
            });

            it('Returns nothing when the cache is not valid', function () {
                const values = withSections({customer: customer}, {cookie: {'mage-cache-sessid': null}});

                expect(validity.getSection(reader(values), 'customer', loggedIn('1'))).toBeNull();
            });

            it('Returns nothing for a missing section', function () {
                expect(validity.getSection(reader(withSections({})), 'customer', loggedIn('1'))).toBeNull();
                expect(validity.getSection(reader(validCache()), 'customer', loggedIn('1'))).toBeNull();
            });

            it('Returns nothing for an outdated section', function () {
                const values = withSections({customer: customer}, {
                    cookie: {'section_data_ids': {customer: now + 1}}
                });

                expect(validity.getSection(reader(values), 'customer', loggedIn('1'))).toBeNull();
            });

            it('Returns nothing for an expired section, only when it is expirable', function () {
                const old = {'summary_count': 2, 'data_id': now - 3600},
                    values = withSections({cart: old, customer: old});

                expect(validity.getSection(reader(values), 'cart', loggedIn('1'))).toBeNull();
                expect(validity.getSection(reader(values), 'customer', loggedIn('1'))).toEqual(old);
                expect(validity.getSection(reader(values), 'cart', loggedIn('1', {expirableSectionNames: []})))
                    .toEqual(old);
            });

            it('Returns nothing for an invalidated section', function () {
                const values = withSections({customer: customer, cart: cart}, {
                    local: {'mage-cache-storage-section-invalidation': {cart: true}}
                });

                expect(validity.getSection(reader(values), 'cart', loggedIn('1'))).toBeNull();
                expect(validity.getSection(reader(values), 'customer', loggedIn('1'))).toEqual(customer);
            });

            it('Returns nothing after a store switch asked for all sections', function () {
                const values = withSections({customer: customer}, {cookie: {'section_data_clean': 'default'}});

                expect(validity.getSection(reader(values), 'customer', loggedIn('1'))).toBeNull();
            });

            it('Applies the login flag for guests too', function () {
                const values = withSections({cart: cart}, {local: {'mage-customer-login': 0}}),
                    guest = loggedIn('1', {isLoggedIn: ''});

                expect(validity.getSection(reader(values), 'cart', guest)).toEqual(cart);
                expect(validity.getSection(reader(values), 'cart', loggedIn('1'))).toBeNull();
            });
        });

        describe('"read" method', function () {
            afterEach(function () {
                window.localStorage.removeItem('storage-validity-test');
                expireCookie('storage-validity-test');
                expireCookie('storage-validity-test-other');
            });

            it('Parses JSON from localStorage and returns null when unset', function () {
                expect(validity.read('local', 'storage-validity-test')).toBeNull();

                window.localStorage.setItem('storage-validity-test', JSON.stringify({customer: {fullname: 'A'}}));
                expect(validity.read('local', 'storage-validity-test')).toEqual({customer: {fullname: 'A'}});
            });

            it('Returns a raw string that is not JSON', function () {
                window.localStorage.setItem('storage-validity-test', 'not json');
                expect(validity.read('local', 'storage-validity-test')).toBe('not json');
            });

            it('Reads and decodes cookies by exact name', function () {
                document.cookie = 'storage-validity-test-other=0; path=/';
                expect(validity.read('cookie', 'storage-validity-test')).toBeNull();

                document.cookie = 'storage-validity-test=1; path=/';
                expect(validity.read('cookie', 'storage-validity-test')).toBe(1);

                document.cookie = 'storage-validity-test=' + encodeURIComponent('a b;c') + '; path=/';
                expect(validity.read('cookie', 'storage-validity-test')).toBe('a b;c');
            });
        });
    });
});
