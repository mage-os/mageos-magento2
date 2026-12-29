<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Elasticsearch\SearchAdapter;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\Api\Search\Document as SearchDocument;
use Magento\Framework\Search\Request\Builder as SearchRequestBuilder;
use Magento\Framework\Search\Request\Config as SearchRequestConfig;
use Magento\Framework\Search\Response\QueryResponse;
use Magento\Indexer\Model\Indexer;
use Magento\Search\Model\AdapterFactory;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Searches with stopwords in different case, and searches that consist of stopwords only
 */
#[DbIsolation(false)]
#[DataFixture(ProductFixture::class, ['name' => 'Yellow Bag', 'sku' => 'stopwords-yellow-bag'], 'yellow')]
#[DataFixture(ProductFixture::class, ['name' => 'The Red Shirt', 'sku' => 'stopwords-red-shirt'], 'red')]
#[DataFixture(ProductFixture::class, ['name' => 'The Blue Hat', 'sku' => 'stopwords-blue-hat'], 'blue')]
#[DataFixture(ProductFixture::class, ['name' => 'Return Of The King', 'sku' => 'stopwords-king'], 'king')]
class QuickSearchStopwordsTest extends TestCase
{
    private const INDEX_PREFIX = 'stopwords_search_test';

    /**
     * @param string $searchTerm
     * @param string $expectedFixture
     */
    #[Config('catalog/search/opensearch_index_prefix', self::INDEX_PREFIX, ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('catalog/search/elasticsearch8_index_prefix', self::INDEX_PREFIX, ScopeInterface::SCOPE_STORE, 'default')]
    #[DataProvider('termWithStopwordDataProvider')]
    public function testQuickSearchIgnoresStopwordCase(string $searchTerm, string $expectedFixture): void
    {
        $response = $this->search('quick_search_container', ['search_term' => $searchTerm]);

        $fixtureIds = $this->getFixtureIds(['yellow', 'red', 'blue']);
        $this->assertEquals(
            $this->getFixtureIds([$expectedFixture]),
            array_values(array_intersect($this->getDocumentIds($response), $fixtureIds))
        );
    }

    /**
     * @return array
     */
    public static function termWithStopwordDataProvider(): array
    {
        return [
            'lowercase stopword' => ['the yellow', 'yellow'],
            'capitalized stopword' => ['The yellow', 'yellow'],
        ];
    }

    /**
     * @param string $searchTerm
     */
    #[Config('catalog/search/opensearch_index_prefix', self::INDEX_PREFIX, ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('catalog/search/elasticsearch8_index_prefix', self::INDEX_PREFIX, ScopeInterface::SCOPE_STORE, 'default')]
    #[DataProvider('stopwordOnlyDataProvider')]
    public function testQuickSearchWithStopwordOnlyFindsNothing(string $searchTerm): void
    {
        $response = $this->search('quick_search_container', ['search_term' => $searchTerm]);

        $this->assertSame([], $this->getDocumentIds($response));
    }

    /**
     * @param string $searchTerm
     */
    #[Config('catalog/search/opensearch_index_prefix', self::INDEX_PREFIX, ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('catalog/search/elasticsearch8_index_prefix', self::INDEX_PREFIX, ScopeInterface::SCOPE_STORE, 'default')]
    #[DataProvider('stopwordOnlyDataProvider')]
    public function testAdvancedSearchByNameWithStopwordOnlyFindsNothing(string $searchTerm): void
    {
        $response = $this->search('advanced_search_container', ['name' => $searchTerm]);

        $this->assertSame([], $this->getDocumentIds($response));
    }

    /**
     * @return array
     */
    public static function stopwordOnlyDataProvider(): array
    {
        return [
            'lowercase "will"' => ['will'],
            'uppercase "will"' => ['WILL'],
            'lowercase "the", a prefix of two product names' => ['the'],
            'uppercase "the", a prefix of two product names' => ['THE'],
        ];
    }

    /**
     * @param string $requestName
     * @param array $bindings
     * @param string $expectedFixture
     */
    #[Config('catalog/search/opensearch_index_prefix', self::INDEX_PREFIX, ScopeInterface::SCOPE_STORE, 'default')]
    #[Config('catalog/search/elasticsearch8_index_prefix', self::INDEX_PREFIX, ScopeInterface::SCOPE_STORE, 'default')]
    #[DataProvider('phraseDataProvider')]
    public function testPhraseWithStopwordsFindsProduct(
        string $requestName,
        array $bindings,
        string $expectedFixture
    ): void {
        $response = $this->search($requestName, $bindings);

        $this->assertSame($this->getFixtureIds([$expectedFixture]), $this->getDocumentIds($response));
    }

    /**
     * @return array
     */
    public static function phraseDataProvider(): array
    {
        $quick = 'quick_search_container';
        $advanced = 'advanced_search_container';

        return [
            'quoted, original case' => [$quick, ['search_term' => '"Return Of The King"'], 'king'],
            'quoted, lowercase stopwords' => [$quick, ['search_term' => '"Return of the King"'], 'king'],
            'quoted, leading stopword' => [$quick, ['search_term' => '"The yellow"'], 'yellow'],
            'advanced, original case' => [$advanced, ['name' => 'Return Of The King'], 'king'],
            'advanced, lowercase stopwords' => [$advanced, ['name' => 'Return of the King'], 'king'],
            'advanced, incomplete last word' => [$advanced, ['name' => 'Return of the Ki'], 'king'],
            'advanced, leading stopword' => [$advanced, ['name' => 'the yellow'], 'yellow'],
        ];
    }

    /**
     * @param string $requestName
     * @param array $bindings
     * @return QueryResponse
     */
    private function search(string $requestName, array $bindings): QueryResponse
    {
        $objectManager = Bootstrap::getObjectManager();
        $indexer = $objectManager->create(Indexer::class);
        $indexer->load('catalogsearch_fulltext');
        $indexer->reindexAll();

        $requestBuilder = $objectManager->create(
            SearchRequestBuilder::class,
            ['config' => $objectManager->create(SearchRequestConfig::class)]
        );
        foreach ($bindings as $placeholder => $value) {
            $requestBuilder->bind($placeholder, $value);
        }
        $requestBuilder->setRequestName($requestName);

        return $objectManager->get(AdapterFactory::class)->create()->query($requestBuilder->create());
    }

    /**
     * @param QueryResponse $response
     * @return int[]
     */
    private function getDocumentIds(QueryResponse $response): array
    {
        $ids = [];
        /** @var SearchDocument $document */
        foreach ($response as $document) {
            $ids[] = (int)$document->getId();
        }
        return $ids;
    }

    /**
     * @param string[] $names
     * @return int[]
     */
    private function getFixtureIds(array $names): array
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        return array_map(static fn ($name) => (int)$fixtures->get($name)->getId(), $names);
    }
}
