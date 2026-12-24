<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 *
 * Black list for the @see \Magento\Test\Integrity\DependencyTest::testUndeclared()
 */
declare(strict_types=1);

return [
    // Stores the class name as frontend model of attributes with the "media_image" input, which only Catalog offers
    'app/code/Magento/Eav/Model/Entity/Attribute.php' => ['Magento\Catalog'],
    // Creates the block for {{block id="..."}} in email templates, which needs a CMS block in Magento_Cms anyway
    'app/code/Magento/Email/Model/Template/Filter.php' => ['Magento\Cms'],
];
