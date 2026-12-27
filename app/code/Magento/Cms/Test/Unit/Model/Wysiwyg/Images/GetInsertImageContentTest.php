<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Cms\Test\Unit\Model\Wysiwyg\Images;

use Magento\Cms\Helper\Wysiwyg\Images;
use Magento\Cms\Model\Wysiwyg\Images\GetInsertImageContent;
use PHPUnit\Framework\TestCase;

/**
 * Check compatibility with callers that still pass the Catalog helper.
 */
class GetInsertImageContentTest extends TestCase
{
    /**
     * @return void
     */
    public function testLegacyNamedArgumentIsOptional(): void
    {
        $images = $this->createStub(Images::class);
        $images->method('idDecode')->willReturn('example.jpg');
        $images->method('getCurrentUrl')->willReturn('https://example.test/media/');
        $legacy = new GetInsertImageContent(imagesHelper: $images, catalogHelper: new \stdClass());
        $current = new GetInsertImageContent($images);

        self::assertSame('/media/example.jpg', $legacy->execute('encoded', true, false));
        self::assertSame('/media/example.jpg', $current->execute('encoded', true, false));
    }
}
