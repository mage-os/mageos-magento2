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
    'magento/module-catalog' => [
        'magento/module-catalog-inventory',
        'magento/module-checkout',
        'magento/module-quote',
        'magento/module-tax',
    ],
    'magento/module-catalog-inventory' => [
        'magento/module-catalog',
        'magento/module-quote',
    ],
    'magento/module-checkout' => [
        'magento/module-catalog',
        'magento/module-catalog-inventory',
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
        'magento/module-payment',
        'magento/module-sales',
        'magento/module-tax',
    ],
    'magento/module-sales' => [
        'magento/module-catalog',
        'magento/module-catalog-inventory',
        'magento/module-checkout',
        'magento/module-payment',
        'magento/module-quote',
        'magento/module-tax',
    ],
    'magento/module-tax' => [
        'magento/module-catalog',
        'magento/module-checkout',
        'magento/module-quote',
        'magento/module-sales',
    ],
];
