<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Framework\Config\Test\Unit;

use Magento\Framework\Config\Converter;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Xsd\Media\TypeDataExtractorInterface;
use Magento\Framework\View\Xsd\Media\TypeDataExtractorPool;
use PHPUnit\Framework\TestCase;

/**
 * Check theme configuration when only some of the media providers are installed.
 */
class ConverterTest extends TestCase
{
    /**
     * A theme can declare catalog images even in a shop without Catalog.
     */
    public function testKeepsExclusionsWithoutMediaExtractors(): void
    {
        $pool = new TypeDataExtractorPool($this->createStub(ObjectManagerInterface::class));
        $view = new \DOMDocument();
        $view->loadXML(
            '<view><media><images module="Magento_Catalog"><image id="thumbnail"/></images></media>'
            . '<exclude><item type="file">js/example.js</item></exclude></view>'
        );

        self::assertSame(['exclude' => ['file' => ['js/example.js']]], (new Converter($pool))->convert($view));
    }

    /**
     * Skipping an unknown node must still let the next registered extractor process its data.
     */
    public function testProcessesRegisteredMediaAfterAnUnknownType(): void
    {
        $view = new \DOMDocument();
        $view->loadXML(
            '<view><media><images module="Magento_Catalog"><image id="thumbnail"/></images>'
            . '<videos module="Magento_ProductVideo"><video id="main" type="play_if_base"/></videos></media></view>'
        );
        $videos = $this->createMock(TypeDataExtractorInterface::class);
        $data = ['media' => ['Magento_ProductVideo' => ['videos' => ['main' => []]]]];
        $videos->expects($this->once())
            ->method('process')
            ->with($view->getElementsByTagName('videos')->item(0), 'media')
            ->willReturn($data);
        $pool = new TypeDataExtractorPool($this->createStub(ObjectManagerInterface::class), ['videos' => $videos]);

        self::assertSame($data, (new Converter($pool))->convert($view));
    }
}
