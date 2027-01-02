/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */

/**
 * Rules that decide whether the customer data cache ("mage-cache-storage" in localStorage) and the sections in
 * it are still current for this page. customer-data.js applies them when it initialises. Templates that show
 * a section at first paint, before RequireJS has loaded, inline this file through
 * Magento\Customer\ViewModel\CustomerDataPreview and use getSection().
 *
 * Keep this file free of dependencies, with no code outside the one define() call: the inlined copy runs
 * with a define() of its own. RequireJS map and mixin configuration do not apply to the inlined copy; to
 * change the rules for both, override this file in a theme.
 *
 * @api
 */
define([], function () {
    'use strict';

    const GLOBAL_SHARE = '0';

    /**
     * @param {String} name
     * @return {String|null} the decoded value, null when the cookie is not set
     */
    function readCookie(name) {
        const prefix = name + '=',
            cookie = document.cookie.split('; ').find(function (item) {
                return item.indexOf(prefix) === 0;
            });

        return cookie === undefined ? null : decodeURIComponent(cookie.substring(prefix.length));
    }

    return {
        /**
         * Storage that keeps the login flag ("mage-customer-login"): a cookie when customer accounts are
         * shared globally, so that every website sees it, localStorage otherwise.
         *
         * @param {String} customerShare - customer/account_share/scope
         * @return {String} "cookie" or "local"
         */
        getLoginStorage: function (customerShare) {
            return customerShare === GLOBAL_SHARE ? 'cookie' : 'local';
        },

        /**
         * Whether the cache has outlived the cookie lifetime. A missing timeout counts as passed.
         *
         * @param {*} timeout - "mage-cache-timeout" from localStorage
         * @return {Boolean}
         */
        isTimedOut: function (timeout) {
            return new Date(timeout) < new Date();
        },

        /**
         * Whether the browser session that filled the cache has ended (the session cookie is gone).
         *
         * @param {*} sessionFlag - the "mage-cache-sessid" cookie
         * @return {Boolean}
         */
        isSessionClosed: function (sessionFlag) {
            return sessionFlag === null || sessionFlag === undefined;
        },

        /**
         * Whether the visitor logged in or out since the cache was filled. An unset flag is not a change.
         *
         * @param {*} storedLogin - "mage-customer-login" from the storage getLoginStorage() names
         * @param {Number} isLoggedIn - 1 on a page rendered for a logged-in customer, 0 otherwise
         * @return {Boolean}
         */
        isLoginChanged: function (storedLogin, isLoggedIn) {
            return storedLogin !== null && storedLogin !== undefined && storedLogin !== isLoggedIn;
        },

        /**
         * Whether an expirable section has outlived its lifetime.
         *
         * @param {Object} section - the stored section
         * @param {Number} lifetime - customer/online_customers/section_data_lifetime, in minutes
         * @param {Number} now - current Unix time, in seconds
         * @return {Boolean}
         */
        isSectionExpired: function (section, lifetime, now) {
            return typeof section === 'object' && section !== null && section['data_id'] + lifetime * 60 <= now;
        },

        /**
         * Whether a section differs from the version the server last sent ("section_data_ids" cookie).
         * A section missing from storage counts as outdated.
         *
         * @param {Object} section - the stored section
         * @param {Number} dataId - the section's entry in the "section_data_ids" cookie
         * @return {Boolean}
         */
        isSectionOutdated: function (section, dataId) {
            return section === undefined ||
                typeof section === 'object' && section !== null && dataId !== section['data_id'];
        },

        /**
         * Whether the cached customer section belongs to a customer of another website.
         *
         * @param {Object} customer - the "customer" section
         * @param {Number|String} websiteId - the current website
         * @return {Boolean}
         */
        isOtherWebsite: function (customer, websiteId) {
            return !!customer && ~~customer.websiteId !== ~~websiteId && ~~customer.websiteId !== 0;
        },

        /**
         * Whether customer-data.js will keep the cache when it initialises on this page.
         *
         * @param {Function} read - (storage, key), storage being "local" or "cookie"; see read()
         * @param {Object} options - customer-data.js settings: isLoggedIn, customerShare
         * @return {Boolean}
         */
        isCacheValid: function (read, options) {
            const isLoggedIn = parseInt(options.isLoggedIn, 10) || 0,
                loginStorage = this.getLoginStorage(options.customerShare);

            return !this.isTimedOut(read('local', 'mage-cache-timeout')) &&
                !this.isSessionClosed(read('cookie', 'mage-cache-sessid')) &&
                !this.isLoginChanged(read(loginStorage, 'mage-customer-login'), isLoggedIn);
        },

        /**
         * A stored section that customer-data.js will show as it is on this page: the cache is valid, and the
         * section will not be reloaded for being expired, outdated or invalidated.
         *
         * @param {Function} read - see read()
         * @param {String} name - section name
         * @param {Object} options - customer-data.js settings: isLoggedIn, customerShare, expirableSectionNames,
         *     expirableSectionLifetime
         * @return {Object|null}
         */
        getSection: function (read, name, options) {
            if (!this.isCacheValid(read, options) || read('cookie', 'section_data_clean')) {
                return null;
            }

            const section = (read('local', 'mage-cache-storage') || {})[name],
                dataIds = read('cookie', 'section_data_ids') || {},
                invalidated = read('local', 'mage-cache-storage-section-invalidation') || {};

            if (typeof section !== 'object' || section === null || invalidated.hasOwnProperty(name) ||
                (options.expirableSectionNames || []).indexOf(name) !== -1 &&
                this.isSectionExpired(section, options.expirableSectionLifetime, Math.floor(Date.now() / 1000)) ||
                dataIds.hasOwnProperty(name) && this.isSectionOutdated(section, dataIds[name])
            ) {
                return null;
            }

            return section;
        },

        /**
         * Read a value from the browser the way js-storage does: JSON when it parses, the raw string
         * otherwise, null when unset. May throw where localStorage is blocked.
         *
         * @param {String} storage - "local" or "cookie"
         * @param {String} key
         * @return {*}
         */
        read: function (storage, key) {
            const value = storage === 'cookie' ? readCookie(key) : window.localStorage.getItem(key);

            try {
                return JSON.parse(value);
            } catch (error) {
                // Not JSON: js-storage returns the raw string.
                return error instanceof SyntaxError ? value : null;
            }
        }
    };
});
