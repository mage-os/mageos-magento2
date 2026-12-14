<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\Ui;

use Magento\Catalog\Block\Adminhtml\Product\Helper\Form\Gallery\Content;
use PHPUnit\Framework\TestCase;

class ProductFormTest extends TestCase
{
    /**
     * Read Catalog's form before ProductVideo can replace the gallery layout during the UI configuration merge.
     */
    public function testImageGalleryDoesNotRequireProductVideo(): void
    {
        $form = simplexml_load_file(dirname(__DIR__, 3) . '/view/adminhtml/ui_component/product_form.xml');
        $gallery = $form->xpath('/form/htmlContent[@name="gallery"]//block/@class');

        self::assertContains(Content::class, array_map('strval', $gallery));
        self::assertSame([], $form->xpath('//block[starts-with(@class, "Magento\\ProductVideo\\")]'));
    }
}
