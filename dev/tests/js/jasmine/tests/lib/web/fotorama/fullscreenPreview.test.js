/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
define([
    'jquery',
    'text!mage/gallery/gallery.html',
    'fotorama/fotorama'
], function ($, galleryTemplate) {
    'use strict';

    describe('lib/web/fotorama/fotorama.js full image in fullscreen', function () {
        var PREVIEW = '.fotorama__img--preview',
            FULL = '.fotorama__img--full',
            colour = 0,
            $element,
            fotorama,
            pageImage,
            fullImage;

        /**
         * A new image on every call, as Fotorama remembers which ones it has loaded.
         */
        function createImage(size) {
            var canvas = document.createElement('canvas'),
                context = canvas.getContext('2d');

            canvas.width = canvas.height = size;
            context.fillStyle = 'rgb(' + ++colour + ', 0, 0)';
            context.fillRect(0, 0, size, size);

            return canvas.toDataURL();
        }

        function wait(time) {
            return new Promise(function (resolve) {
                setTimeout(resolve, time);
            });
        }

        function find(selector) {
            return fotorama.activeFrame.$stageFrame.find(selector);
        }

        function createGallery(full) {
            pageImage = createImage(20);
            fullImage = full || createImage(40);
            $element = $('<div></div>').append(galleryTemplate).appendTo('body');
            fotorama = $element.find('[data-gallery-role="gallery"]').fotorama({
                data: [{img: pageImage, full: fullImage, thumb: pageImage}],
                allowfullscreen: true,
                width: 100,
                height: 100
            }).data('fotorama');

            return wait(200);
        }

        function press() {
            fotorama.activeFrame.$stageFrame[0]
                .dispatchEvent(new MouseEvent('mousedown', {bubbles: true, cancelable: true, which: 1}));
        }

        function release() {
            document.dispatchEvent(new MouseEvent('mouseup', {bubbles: true, cancelable: true}));
        }

        afterEach(function () {
            fotorama.cancelFullScreen();
            fotorama.destroy();
            $element.remove();
        });

        it('shows the page-size image until the full image has loaded', function () {
            return createGallery().then(function () {
                fotorama.requestFullScreen();

                expect(find(PREVIEW).length).toBe(1);
                expect(find(PREVIEW)[0].src).toBe(fullImage);
                expect(find(PREVIEW)[0].style.backgroundImage).toContain(pageImage);

                return wait(200);
            }).then(function () {
                expect(find(PREVIEW).length).toBe(0);
                expect(find(FULL).length).toBe(1);
                expect(find(FULL)[0].src).toBe(fullImage);
                expect(find(FULL)[0].style.backgroundImage).toBe('');
            });
        });

        it('falls back to the page-size image when the full image is broken', function () {
            return createGallery('data:image/png;base64,broken' + ++colour).then(function () {
                fotorama.requestFullScreen();

                return wait(400);
            }).then(function () {
                expect(find(PREVIEW).length).toBe(0);
                expect(find(FULL).length).toBe(1);
                expect(find(FULL)[0].src).toBe(pageImage);
            });
        });

        it('does not hold back the full image because of the click that opened the popup', function () {
            return createGallery().then(function () {
                press();
                release();
                fotorama.requestFullScreen();

                return wait(200);
            }).then(function () {
                expect(find(FULL).length).toBe(1);
            });
        });

        it('still holds back the full image during a swipe in the popup', function () {
            return createGallery().then(function () {
                fotorama.requestFullScreen();
                press();

                return wait(200);
            }).then(function () {
                expect(find(FULL).length).toBe(0);
                release();

                return wait(900);
            }).then(function () {
                expect(find(FULL).length).toBe(1);
            });
        });
    });
});
