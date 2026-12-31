<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\MediaContent\Plugin;

use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\ObjectManagerInterface;
use Magento\MediaContentApi\Api\Data\ContentAssetLinkInterface;
use Magento\MediaContentApi\Api\Data\ContentIdentityInterface;
use Magento\MediaContentApi\Api\GetAssetIdsByContentIdentityInterface;
use Magento\MediaContentApi\Api\SaveContentAssetLinksInterface;
use Magento\MediaGalleryApi\Api\Data\AssetInterface;
use Magento\MediaGalleryApi\Api\DeleteDirectoriesByPathsInterface;
use Magento\MediaGalleryApi\Api\GetAssetsByPathsInterface;
use Magento\MediaGalleryApi\Api\SaveAssetsInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Tests which links are removed together with a directory of images
 */
class MediaGalleryAssetDeleteByDirectoryPathTest extends TestCase
{
    private const FOLDERS_CONFIG_PATH
        = 'system/media_storage_configuration/allowed_resources/media_gallery_image_folders';

    private const ROOT = 'testDeleteLinks';

    /**
     * @var ObjectManagerInterface
     */
    private $objectManager;

    /**
     * @var array
     */
    private $allowedFolders;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $config = $this->objectManager->get(MutableScopeConfigInterface::class);
        $this->allowedFolders = $config->getValue(self::FOLDERS_CONFIG_PATH, 'default');
        $config->setValue(self::FOLDERS_CONFIG_PATH, array_merge($this->allowedFolders, [self::ROOT]));
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->objectManager->get(MutableScopeConfigInterface::class)
            ->setValue(self::FOLDERS_CONFIG_PATH, $this->allowedFolders);
        $this->objectManager->get(Filesystem::class)->getDirectoryWrite(DirectoryList::MEDIA)->delete(self::ROOT);
    }

    /**
     * Images of the directories whose names are only similar keep their links
     */
    public function testOnlyLinksOfTheDirectoryAreRemoved(): void
    {
        $directory = self::ROOT . '/season_25';
        $removed = [$directory . '/first.jpg', $directory . '/inside/second.jpg'];
        $kept = [
            self::ROOT . '/season_25-copy/third.jpg',
            self::ROOT . '/Season_25/fourth.jpg',
            self::ROOT . '/Season_25-Mixed/fifth.jpg',
            self::ROOT . '/season-25/sixth.jpg',
        ];
        $content = $this->objectManager->create(
            ContentIdentityInterface::class,
            ['entityType' => 'catalog_product', 'entityId' => 42, 'field' => 'description']
        );
        $this->saveLinkedAssets(array_merge($removed, $kept), $content);
        $this->objectManager->get(Filesystem::class)->getDirectoryWrite(DirectoryList::MEDIA)->create($directory);

        $this->objectManager->get(DeleteDirectoriesByPathsInterface::class)->execute([$directory]);

        $this->assertEqualsCanonicalizing(
            $this->getAssetIds($kept),
            $this->objectManager->get(GetAssetIdsByContentIdentityInterface::class)->execute($content)
        );
    }

    /**
     * Save images that are used in the content
     *
     * @param string[] $paths
     * @param ContentIdentityInterface $content
     * @return void
     */
    private function saveLinkedAssets(array $paths, ContentIdentityInterface $content): void
    {
        $assets = [];
        foreach ($paths as $path) {
            $assets[] = $this->objectManager->create(
                AssetInterface::class,
                [
                    'path' => $path,
                    'title' => 'Image',
                    'contentType' => 'image/jpeg',
                    'width' => 10,
                    'height' => 10,
                    'size' => 100,
                    'source' => 'Local',
                ]
            );
        }
        $this->objectManager->get(SaveAssetsInterface::class)->execute($assets);
        $links = [];
        foreach ($this->getAssetIds($paths) as $assetId) {
            $links[] = $this->objectManager->create(
                ContentAssetLinkInterface::class,
                ['assetId' => $assetId, 'contentIdentity' => $content]
            );
        }
        $this->assertCount(count($paths), $links);
        $this->objectManager->get(SaveContentAssetLinksInterface::class)->execute($links);
    }

    /**
     * Get the IDs of the images
     *
     * @param string[] $paths
     * @return int[]
     */
    private function getAssetIds(array $paths): array
    {
        return array_map(
            static fn (AssetInterface $asset): int => (int)$asset->getId(),
            $this->objectManager->get(GetAssetsByPathsInterface::class)->execute($paths)
        );
    }
}
