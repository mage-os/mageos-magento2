<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backend\Test\Unit\Block;

use Magento\Backend\Block\GlobalSearch;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\TestCase;

class GlobalSearchTest extends TestCase
{
    public function testGetPreviewLinksSortsTheLinksOfAllModules(): void
    {
        $links = [
            'extension' => ['id' => 'e', 'label' => 'Extension', 'path' => 'extension/index/index/'],
            'orders' => ['id' => 'o', 'label' => 'Orders', 'path' => 'sales/order/index/', 'sort_order' => 20],
            'products' => ['id' => 'p', 'label' => 'Products', 'path' => 'catalog/product/index/', 'sort_order' => 10],
        ];

        $this->assertSame(
            ['products', 'orders', 'extension'],
            array_keys($this->createBlock(['preview_links' => $links])->getPreviewLinks())
        );
    }

    public function testGetPreviewLinksWithoutModulesThatAddLinks(): void
    {
        $this->assertSame([], $this->createBlock([])->getPreviewLinks());
    }

    /**
     * @param array $data
     * @return GlobalSearch
     */
    private function createBlock(array $data): GlobalSearch
    {
        $objectManager = new ObjectManager($this);
        $objectManager->prepareObjectManager();

        return $objectManager->getObject(GlobalSearch::class, ['data' => $data]);
    }
}
