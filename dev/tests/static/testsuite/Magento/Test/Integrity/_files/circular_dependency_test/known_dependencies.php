<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 *
 * Requirements in composer.json that are part of a circular dependency, keyed by the requiring module.
 * Only add an entry if the required module is the more basic one, so that an older requirement causes the cycle.
 * Remove entries when a module no longer needs the other one.
 *
 * @see \Magento\Test\Integrity\CircularDependencyTest
 */
declare(strict_types=1);

return [
    'magento/module-bundle' => [
        'magento/module-catalog',
        'magento/module-catalog-inventory',
        'magento/module-catalog-rule',
        'magento/module-checkout',
        'magento/module-gift-message',
        'magento/module-quote',
        'magento/module-sales',
        'magento/module-tax',
    ],
    'magento/module-catalog' => [
        'magento/module-catalog-inventory',
        'magento/module-catalog-rule',
        'magento/module-checkout',
        'magento/module-msrp',
        'magento/module-quote',
        'magento/module-tax',
        'magento/module-wishlist',
    ],
    'magento/module-catalog-inventory' => [
        'magento/module-catalog',
        'magento/module-quote',
    ],
    'magento/module-catalog-rule' => [
        'magento/module-catalog',
        'magento/module-quote',
        'magento/module-rule',
    ],
    'magento/module-checkout' => [
        'magento/module-catalog',
        'magento/module-catalog-inventory',
        'magento/module-msrp',
        'magento/module-payment',
        'magento/module-quote',
        'magento/module-sales',
        'magento/module-sales-rule',
        'magento/module-shipping',
        'magento/module-tax',
    ],
    'magento/module-downloadable' => [
        'magento/module-catalog',
        'magento/module-catalog-inventory',
        'magento/module-checkout',
        'magento/module-gift-message',
        'magento/module-quote',
        'magento/module-sales',
        'magento/module-tax',
    ],
    'magento/module-gift-message' => [
        'magento/module-catalog',
        'magento/module-checkout',
        'magento/module-quote',
        'magento/module-sales',
    ],
    'magento/module-msrp' => [
        'magento/module-catalog',
        'magento/module-downloadable',
        'magento/module-tax',
    ],
    'magento/module-multishipping' => [
        'magento/module-checkout',
        'magento/module-payment',
        'magento/module-quote',
        'magento/module-sales',
        'magento/module-tax',
    ],
    'magento/module-payment' => [
        'magento/module-checkout',
        'magento/module-quote',
        'magento/module-sales',
    ],
    'magento/module-quote' => [
        'magento/module-catalog',
        'magento/module-catalog-inventory',
        'magento/module-checkout',
        'magento/module-payment',
        'magento/module-sales',
        'magento/module-shipping',
        'magento/module-tax',
    ],
    'magento/module-reports' => [
        'magento/module-catalog',
        'magento/module-catalog-inventory',
        'magento/module-downloadable',
        'magento/module-quote',
        'magento/module-review',
        'magento/module-sales',
        'magento/module-sales-rule',
        'magento/module-tax',
        'magento/module-wishlist',
    ],
    'magento/module-review' => [
        'magento/module-catalog',
    ],
    'magento/module-rule' => [
        'magento/module-catalog',
    ],
    'magento/module-sales' => [
        'magento/module-bundle',
        'magento/module-catalog',
        'magento/module-catalog-inventory',
        'magento/module-checkout',
        'magento/module-gift-message',
        'magento/module-payment',
        'magento/module-quote',
        'magento/module-reports',
        'magento/module-sales-rule',
        'magento/module-shipping',
        'magento/module-tax',
    ],
    'magento/module-sales-rule' => [
        'magento/module-catalog',
        'magento/module-catalog-rule',
        'magento/module-multishipping',
        'magento/module-payment',
        'magento/module-quote',
        'magento/module-reports',
        'magento/module-rule',
        'magento/module-sales',
        'magento/module-shipping',
        'magento/module-tax',
    ],
    'magento/module-shipping' => [
        'magento/module-catalog',
        'magento/module-catalog-inventory',
        'magento/module-payment',
        'magento/module-quote',
        'magento/module-sales',
        'magento/module-tax',
    ],
    'magento/module-tax' => [
        'magento/module-catalog',
        'magento/module-checkout',
        'magento/module-quote',
        'magento/module-reports',
        'magento/module-sales',
        'magento/module-shipping',
    ],
    'magento/module-wishlist' => [
        'magento/module-catalog',
        'magento/module-catalog-inventory',
        'magento/module-checkout',
        'magento/module-sales',
    ],
];
