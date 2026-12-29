<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Elasticsearch\SearchAdapter\Query\Preprocessor;

use Magento\Elasticsearch\Model\Adapter\Index\Config\EsConfigInterface;
use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\Filesystem\Directory\Read;
use Magento\Framework\Filesystem\Directory\ReadFactory;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

class StopwordsTest extends TestCase
{
    /**
     * @var bool
     */
    private $isConfigCacheEnabled;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $cacheState = $objectManager->get(StateInterface::class);
        $this->isConfigCacheEnabled = $cacheState->isEnabled(ConfigCache::TYPE_IDENTIFIER);
        $cacheState->setEnabled(ConfigCache::TYPE_IDENTIFIER, true);
        $objectManager->get(ConfigCache::class)->clean();
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $objectManager->get(ConfigCache::class)->clean();
        $objectManager->get(StateInterface::class)
            ->setEnabled(ConfigCache::TYPE_IDENTIFIER, $this->isConfigCacheEnabled);
    }

    /**
     * The cache replaces special characters in ids, files with similar names still need their own entry
     */
    public function testFilesWithSimilarNamesAreCachedSeparately(): void
    {
        $files = ['stopwords-brand.csv' => "der\ndie", 'stopwords_brand.csv' => "the\na"];

        foreach (['first search', 'cached'] as $message) {
            $this->assertSame('the yellow', $this->process('stopwords-brand.csv', $files), $message);
            $this->assertSame('der yellow', $this->process('stopwords_brand.csv', $files), $message);
        }
    }

    /**
     * Remove the stopwords of the given file from a query
     *
     * @param string $filename
     * @param string[] $files contents by file name
     * @return string
     */
    private function process(string $filename, array $files): string
    {
        $esConfig = $this->createStub(EsConfigInterface::class);
        $esConfig->method('getStopwordsInfo')->willReturn(['default' => $filename]);
        $directory = $this->createStub(Read::class);
        $directory->method('stat')->willReturn(['mtime' => 0]);
        $directory->method('readFile')->willReturnCallback(fn (string $path) => $files[$path]);
        $readFactory = $this->createStub(ReadFactory::class);
        $readFactory->method('create')->willReturn($directory);

        return Bootstrap::getObjectManager()
            ->create(Stopwords::class, ['esConfig' => $esConfig, 'readFactory' => $readFactory])
            ->process('der the yellow');
    }
}
