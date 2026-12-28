/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */

define([
    'mage/utils/template'
], function (utils) {
    'use strict';

    describe('mage/utils/template template()', function () {
        var data = {
            name: 'value'
        };

        it('renders a string template', function () {
            expect(utils.template('${ $.name }', data)).toBe('value');
        });

        it('renders a template that is JSON text without "__disableTmpl"', function () {
            expect(utils.template('{"key": "${ $.name }"}', data)).toBe('{"key": "value"}');
        });

        it('does not render a template that is JSON text with "__disableTmpl"', function () {
            var tmpl = '{"key": "${ $.name }", "__disableTmpl": true}';

            expect(utils.template(tmpl, data)).toBe(tmpl);
        });

        it('treats JSON text with leading whitespace like any other JSON text', function () {
            var tmpl = '\n  ["${ $.name }", "__disableTmpl"]';

            expect(utils.template(tmpl, data)).toBe(tmpl);
        });

        it('renders a template that is not JSON even if it mentions "__disableTmpl"', function () {
            expect(utils.template('__disableTmpl ${ $.name }', data)).toBe('__disableTmpl value');
        });

        it('does not parse a template as JSON if it cannot be a JSON object or array', function () {
            spyOn(JSON, 'parse').and.callThrough();

            utils.template('${ $.name }', data);

            expect(JSON.parse).not.toHaveBeenCalled();
        });

        it('respects "__disableTmpl: true" on an object', function () {
            var result = utils.template({
                key: '${ $.name }',
                name: 'value',
                __disableTmpl: true
            });

            expect(result.key).toBe('${ $.name }');
        });

        it('respects "__disableTmpl" for a single property of an object', function () {
            var result = utils.template({
                first: '${ $.name }',
                second: '${ $.name }',
                name: 'value',
                __disableTmpl: {
                    first: true
                }
            });

            expect(result.first).toBe('${ $.name }');
            expect(result.second).toBe('value');
        });
    });
});
