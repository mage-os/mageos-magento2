<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 *
 * Black list for the @see \Magento\Test\Integrity\DependencyTest::testUndeclared()
 */
return [
    // The dashboard belongs to Reports. Its layouts and templates stay in Backend, where themes override them by path
    'app/code/Magento/Backend/view/adminhtml/layout/adminhtml_dashboard_customersmost.xml' => ['Magento\Reports'],
    'app/code/Magento/Backend/view/adminhtml/layout/adminhtml_dashboard_customersnewest.xml' => ['Magento\Reports'],
    'app/code/Magento/Backend/view/adminhtml/layout/adminhtml_dashboard_index.xml' => ['Magento\Reports'],
    'app/code/Magento/Backend/view/adminhtml/layout/adminhtml_dashboard_productsviewed.xml' => ['Magento\Reports'],
    'app/code/Magento/Backend/view/adminhtml/templates/dashboard/chart.phtml' => ['Magento\Reports'],
    'app/code/Magento/Backend/view/adminhtml/templates/dashboard/chart/disabled.phtml' => ['Magento\Reports'],
    'app/code/Magento/Backend/view/adminhtml/templates/dashboard/chart/period.phtml' => ['Magento\Reports'],
    'app/code/Magento/Backend/view/adminhtml/templates/dashboard/graph.phtml' => ['Magento\Reports'],
    'app/code/Magento/Backend/view/adminhtml/templates/dashboard/totalbar.phtml' => ['Magento\Reports'],
    // These load the script of the admin order form, but only in grids that belong to that form
    'app/code/Magento/Backend/view/adminhtml/templates/dashboard/grid.phtml' => ['Magento\Sales'],
    'app/code/Magento/Backend/view/adminhtml/templates/widget/grid.phtml' => ['Magento\Sales'],
    // Also checks if the grid shows a product collection
    'app/code/Magento/Backend/view/adminhtml/templates/widget/grid/extended.phtml' => [
        'Magento\Sales',
        'Magento\Catalog',
    ],
    // Dashboard::getWishlistUrl() only builds a link to the wish list page, so Customer works without Magento_Wishlist
    'app/code/Magento/Customer/Block/Account/Dashboard.php' => ['Magento\Wishlist'],
    // Stores the class name as frontend model of attributes with the "media_image" input, which only Catalog offers
    'app/code/Magento/Eav/Model/Entity/Attribute.php' => ['Magento\Catalog'],
    // Creates the block for {{block id="..."}} in email templates, which needs a CMS block in Magento_Cms anyway
    'app/code/Magento/Email/Model/Template/Filter.php' => ['Magento\Cms'],
    // Skips the customers if their table doesn't exist
    'app/code/Magento/Integration/Setup/Patch/Data/RemoveInactiveTokens.php' => ['Magento\Customer'],
    // The Admin only offers categories, products and CMS pages if the module for their URL rewrites is enabled
    'app/code/Magento/UrlRewrite/Block/Selector.php' => ['Magento\CatalogUrlRewrite', 'Magento\CmsUrlRewrite'],
    'app/code/Magento/UrlRewrite/Controller/Adminhtml/Url/Rewrite.php' => [
        'Magento\Catalog',
        'Magento\CatalogUrlRewrite',
        'Magento\Cms',
        'Magento\CmsUrlRewrite',
    ],
    'app/code/Magento/UrlRewrite/Controller/Adminhtml/Url/Rewrite/Edit.php' => [
        'Magento\CatalogUrlRewrite',
        'Magento\CmsUrlRewrite',
    ],
    // Fixture for integration tests
    'app/code/Magento/UrlRewrite/Test/Fixture/CmsPage.php' => ['Magento\Cms'],
];
