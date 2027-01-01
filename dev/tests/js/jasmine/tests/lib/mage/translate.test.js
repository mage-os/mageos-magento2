/**
 * Copyright 2017 Adobe
 * All Rights Reserved.
 */
/* eslint-disable max-nested-callbacks */
define([
    'squire',
    'jquery',
    'mage/translate'
], function (Squire, $) {
    'use strict';

    // be careful with test variation order as one variation can affect another one
    describe('Test for mage/translate jQuery plugin', function () {
        it('works with one string as parameter', function () {
            $.mage.translate.add('Hello World!');
            expect('Hello World!').toEqual($.mage.translate.translate('Hello World!'));
        });
        it('works with translation alias __', function () {
            $.mage.translate.add('Hello World!');
            expect('Hello World!').toEqual($.mage.__('Hello World!'));
        });
        it('works with one array as parameter', function () {
            $.mage.translate.add(['Hello World!', 'Bonjour tout le monde!']);
            expect('Hello World!').toEqual($.mage.translate.translate('Hello World!'));
        });
        it('works with one object as parameter', function () {
            var translation = {
                'Hello World!': 'Bonjour tout le monde!'
            };

            $.mage.translate.add(translation);
            expect(translation['Hello World!']).toEqual($.mage.translate.translate('Hello World!'));

            translation = {
                'Hello World!': 'Hallo Welt!',
                'Some text with symbols!-+"%#*': 'Ein Text mit Symbolen!-+"%#*',
                'Text with empty value': ''
            };

            $.mage.translate.add(translation);
            $.each(translation, function (key) {
                expect(translation[key]).toEqual($.mage.translate.translate(key));
            });
        });
        it('works with two string as parameter', function () {
            $.mage.translate.add('Hello World!', 'Bonjour tout le monde!');
            expect('Bonjour tout le monde!').toEqual($.mage.translate.translate('Hello World!'));
        });
    });

    describe('mage/translate with an empty mageTranslationDictionary', function () {
        var injector;

        beforeEach(function () {
            injector = new Squire();
            injector.mock('mageTranslationDictionary', []);
        });

        afterEach(function () {
            try {
                injector.clean();
                injector.remove();
            } catch (e) {}
        });

        it('returns the input for prototype members and stored translations', function (done) {
            injector.require(['jquery', 'mage/translate'], function ($) {
                expect($.mage.__('with')).toEqual('with');
                expect($.mage.__('map')).toEqual('map');
                expect($.mage.__('length')).toEqual('length');
                expect($.mage.__('constructor')).toEqual('constructor');

                $.mage.translate.add({
                    'Hello World!': 'Hallo Welt!'
                });

                expect($.mage.__('toString')).toEqual('toString');
                expect($.mage.__('hasOwnProperty')).toEqual('hasOwnProperty');
                expect($.mage.__('constructor')).toEqual('constructor');
                expect($.mage.__('Hello World!')).toEqual('Hallo Welt!');
                done();
            });
        });
    });

});
