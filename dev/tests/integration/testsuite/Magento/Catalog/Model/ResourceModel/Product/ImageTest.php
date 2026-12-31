<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\ResourceModel\Product;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Store\Test\Fixture\Website as WebsiteFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Tests which images are resized
 */
class ImageTest extends TestCase
{
    private const IMAGES = ['/m/a/magento_image.jpg', '/m/a/magento_thumbnail.jpg'];

    /**
     * @magentoDataFixture Magento/Catalog/_files/product_with_multiple_images.php
     */
    public function testAllImagesOfAProductAreUsed(): void
    {
        /** @var Image $image */
        $image = Bootstrap::getObjectManager()->create(Image::class, ['batchSize' => 1]);

        $rows = iterator_to_array($image->getUsedProductImages(), false);

        $this->assertSame(self::IMAGES, array_column($rows, 'filepath'));
        $this->assertSame(['1', '1'], array_column($rows, 'website_ids'));
        $this->assertSame(2, $image->getCountUsedProductImages());
    }

    /**
     * @magentoDataFixture Magento/Catalog/_files/product_with_multiple_images.php
     */
    public function testRelatedWebsitesOfEveryImage(): void
    {
        /** @var Image $image */
        $image = Bootstrap::getObjectManager()->create(Image::class);

        foreach (self::IMAGES as $path) {
            $this->assertSame([1], $image->getRelatedWebsiteIds($path));
        }
    }

    /**
     * A path in another letter case is another file, and a file of two products is one file for the websites of both
     */
    #[
        DataFixture(WebsiteFixture::class, as: 'website'),
        DataFixture(ProductFixture::class, as: 'first'),
        DataFixture(ProductFixture::class, ['website_ids' => [1, '$website.id$']], 'second'),
    ]
    public function testPathsAreComparedWithTheirLetterCase(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $websiteId = (int)$fixtures->get('website')->getId();
        $first = (int)$fixtures->get('first')->getId();
        $second = (int)$fixtures->get('second')->getId();
        $this->addImage('/x/y/xyruby.jpg', $first);
        $this->addImage('/x/y/xyRuby.jpg', $second);
        $this->addImage('/s/h/shared.jpg', $first);
        $this->addImage('/s/h/shared.jpg', $second);
        $expected = [
            '/s/h/shared.jpg' => [1, $websiteId],
            '/x/y/xyRuby.jpg' => [1, $websiteId],
            '/x/y/xyruby.jpg' => [1],
        ];

        foreach ([1, 2, 100] as $batchSize) {
            /** @var Image $image */
            $image = Bootstrap::getObjectManager()->create(Image::class, ['batchSize' => $batchSize]);
            $rows = iterator_to_array($image->getUsedProductImages(), false);

            $this->assertEqualsCanonicalizing(array_keys($expected), array_column($rows, 'filepath'));
            $this->assertSame(3, $image->getCountUsedProductImages());
            foreach ($rows as $row) {
                $websiteIds = array_map('intval', explode(',', $row['website_ids']));
                sort($websiteIds);
                $this->assertSame($expected[$row['filepath']], $websiteIds);
                $this->assertEqualsCanonicalizing(
                    $expected[$row['filepath']],
                    $image->getRelatedWebsiteIds($row['filepath'])
                );
            }
        }
        $this->assertSame([], $image->getRelatedWebsiteIds('/x/y/XYRUBY.jpg'));
    }

    /**
     * Add an image to the gallery of a product
     *
     * @param string $path
     * @param int $productId
     * @return void
     */
    private function addImage(string $path, int $productId): void
    {
        $gallery = Bootstrap::getObjectManager()->get(Gallery::class);
        $attributeId = Bootstrap::getObjectManager()->get(ProductAttributeRepositoryInterface::class)
            ->get('media_gallery')
            ->getAttributeId();
        $valueId = $gallery->insertGallery(
            ['attribute_id' => $attributeId, 'media_type' => 'image', 'value' => $path]
        );
        $gallery->bindValueToEntity($valueId, $productId);
        $linkField = Bootstrap::getObjectManager()->get(MetadataPool::class)
            ->getMetadata(ProductInterface::class)
            ->getLinkField();
        $gallery->insertGalleryValueInStore(
            ['value_id' => $valueId, 'store_id' => 0, $linkField => $productId, 'position' => 1, 'disabled' => 0]
        );
    }
}
