<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 *
 * Black list for the @see \Magento\Test\Integrity\DependencyTest::testUndeclared()
 */
return [
    // Dashboard::getWishlistUrl() only builds a link to the wish list page, so Customer works without Magento_Wishlist
    'app/code/Magento/Customer/Block/Account/Dashboard.php' => ['Magento\Wishlist'],
    // Stores the class name as frontend model of attributes with the "media_image" input, which only Catalog offers
    'app/code/Magento/Eav/Model/Entity/Attribute.php' => ['Magento\Catalog'],
    // Creates the block for {{block id="..."}} in email templates, which needs a CMS block in Magento_Cms anyway
    'app/code/Magento/Email/Model/Template/Filter.php' => ['Magento\Cms'],
];
