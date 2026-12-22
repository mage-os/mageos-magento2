<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Theme\Block\Html\Header;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\View\Asset\Repository;
use Magento\Framework\View\Asset\RepositoryMap;
use Magento\Framework\View\DesignInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;
use PHPUnit\Framework\TestCase;

/**
 * Checks the URLs inlined critical CSS gets when a compact deployment keeps files in other packages.
 */
#[AppArea('frontend')]
#[AppIsolation(true)]
class CriticalCssTest extends TestCase
{
    /**
     * The package that a compact deployment keeps Luma's inherited loader image in.
     */
    private const BASE_PACKAGE = ['area' => 'base', 'theme' => 'Magento/base', 'locale' => 'default'];

    private const IMAGE_FILE_ID = 'images/loader-2.gif';

    /**
     * @var ObjectManager
     */
    private $objectManager;

    /**
     * @var WriteInterface
     */
    private $staticDir;

    /**
     * Paths in the static directory that the test wrote, with their previous content or null
     *
     * @var array
     */
    private $writtenFiles = [];

    /**
     * Directories in the static directory that the test created
     *
     * @var string[]
     */
    private $createdDirectories = [];

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $this->staticDir = $this->objectManager->get(Filesystem::class)
            ->getDirectoryWrite(DirectoryList::STATIC_VIEW);
        $this->objectManager->get(DesignInterface::class)->setDesignTheme('Magento/luma', 'frontend');
        // RepositoryMap keeps a map once it has read it, so use an instance that has not read one yet.
        $this->objectManager->addSharedInstance(
            $this->objectManager->create(RepositoryMap::class),
            RepositoryMap::class
        );
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        foreach (array_reverse($this->writtenFiles, true) as $path => $content) {
            if ($content === null) {
                $this->staticDir->delete($path);
            } else {
                $this->staticDir->writeFile($path, $content);
            }
        }
        foreach (array_reverse($this->createdDirectories) as $path) {
            if ($this->staticDir->isDirectory($path) && !$this->staticDir->read($path)) {
                $this->staticDir->delete($path);
            }
        }
        $this->objectManager->removeSharedInstance(RepositoryMap::class);
    }

    /**
     * Luma's critical.css references ../images/loader-2.gif, which a compact deployment keeps in
     * the base package while the stylesheet stays in Luma's package.
     */
    public function testInlinedUrlPointsToTheFileInTheMappedPackage(): void
    {
        $assetRepo = $this->objectManager->get(Repository::class);
        // Write map.json before anything asks the repository for an asset, which reads the map.
        $themePackage = $assetRepo->getStaticViewFileContext()->getPath();
        $basePackage = implode('/', self::BASE_PACKAGE);
        $this->assertNotSame($basePackage, $themePackage);
        // Deploy\Package\Processor\PostProcessor\Map writes the parent packages' files to map.json.
        $this->writeStaticFile(
            $themePackage . '/' . RepositoryMap::MAP_NAME,
            json_encode([self::IMAGE_FILE_ID => self::BASE_PACKAGE])
        );
        $this->writeStaticFile($basePackage . '/' . self::IMAGE_FILE_ID, 'GIF89a');
        $stylesheet = $assetRepo->createAsset('css/critical.css');
        $this->assertSame($themePackage, $stylesheet->getContext()->getPath());
        $this->assertStringContainsString('url(../images/loader-2.gif)', $stylesheet->getContent());

        $criticalCss = $this->objectManager->create(CriticalCss::class, ['filePath' => 'css/critical.css']);
        $content = $criticalCss->getCriticalCssData();

        $this->assertSame(1, preg_match('~url\(([^)]+/images/loader-2\.gif)\)~', $content, $match), $content);
        $staticBaseUrl = $stylesheet->getContext()->getBaseUrl();
        $this->assertStringStartsWith($staticBaseUrl, $match[1]);
        $deployedPath = substr($match[1], strlen($staticBaseUrl));
        $this->assertSame($basePackage . '/' . self::IMAGE_FILE_ID, $deployedPath);
        $this->assertTrue($this->staticDir->isFile($deployedPath));
    }

    /**
     * Write a file to the static directory, remembering what to restore.
     *
     * @param string $path
     * @param string $content
     * @return void
     */
    private function writeStaticFile(string $path, string $content): void
    {
        $directories = [];
        for ($directory = dirname($path); $directory !== '.'; $directory = dirname($directory)) {
            if ($this->staticDir->isDirectory($directory)) {
                break;
            }
            $directories[] = $directory;
        }
        $this->createdDirectories = array_merge($this->createdDirectories, array_reverse($directories));
        if (!array_key_exists($path, $this->writtenFiles)) {
            $this->writtenFiles[$path] = $this->staticDir->isFile($path) ? $this->staticDir->readFile($path) : null;
        }
        $this->staticDir->writeFile($path, $content);
    }
}
