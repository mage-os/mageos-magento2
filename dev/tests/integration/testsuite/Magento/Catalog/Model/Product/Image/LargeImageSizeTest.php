<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Product\Image;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Image\Factory as ImageFactory;
use Magento\Framework\View\ConfigInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks the size of the large product images of the default themes.
 */
#[AppArea('frontend')]
class LargeImageSizeTest extends TestCase
{
    #[DataProvider('imageProvider')]
    public function testLargeImagesAreLimitedWithoutFrame(
        string $themePath,
        string $imageId,
        array $sourceSize,
        array $expectedSize
    ): void {
        $objectManager = Bootstrap::getObjectManager();
        $theme = $objectManager->get(ThemeProviderInterface::class)->getThemeByFullPath($themePath);
        $attributes = $objectManager->get(ConfigInterface::class)
            ->getViewConfig(['area' => 'frontend', 'themeModel' => $theme])
            ->getMediaAttributes('Magento_Catalog', 'images', $imageId);

        $directory = $objectManager->get(Filesystem::class)->getDirectoryWrite(DirectoryList::TMP);
        $directory->create();
        $file = $directory->getAbsolutePath('large-image-size-test.png');
        imagepng(imagecreatetruecolor(...$sourceSize), $file);

        try {
            $image = $objectManager->get(ImageFactory::class)->create($file);
            $image->constrainOnly(true);
            $image->keepAspectRatio(true);
            $image->keepFrame($attributes['frame']);
            $image->resize($attributes['width'], $attributes['height']);

            $this->assertSame($expectedSize, [$image->getOriginalWidth(), $image->getOriginalHeight()]);
        } finally {
            $directory->delete('large-image-size-test.png');
        }
    }

    public static function imageProvider(): array
    {
        $cases = [];

        foreach (['frontend/Magento/blank', 'frontend/Magento/luma'] as $theme) {
            foreach (['product_page_image_large', 'product_swatch_image_large'] as $imageId) {
                $cases["$theme $imageId, large source"] = [$theme, $imageId, [4500, 2250], [3840, 1920]];
                $cases["$theme $imageId, small source"] = [$theme, $imageId, [80, 60], [80, 60]];
            }
        }

        return $cases;
    }
}
