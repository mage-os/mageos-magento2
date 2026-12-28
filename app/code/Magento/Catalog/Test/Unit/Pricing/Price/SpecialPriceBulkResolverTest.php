<?php
/**
 * Copyright 2023 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\Pricing\Price;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Pricing\Price\SpecialPriceBulkResolver;
use Magento\Eav\Model\Entity\Collection\AbstractCollection;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\EntityManager\EntityMetadataInterface;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Module\Manager;
use Magento\Framework\Session\SessionManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class SpecialPriceBulkResolverTest extends TestCase
{
    use MockCreationTrait;
    /**
     * @var ResourceConnection|MockObject
     */
    private ResourceConnection $resource;

    /**
     * @var MetadataPool|MockObject
     */
    private MetadataPool $metadataPool;

    /**
     * @var SpecialPriceBulkResolver|MockObject
     */
    private SpecialPriceBulkResolver $specialPriceBulkResolver;

    /**
     * @var CustomerSession|MockObject
     */
    private CustomerSession $customerSession;

    /**
     * @var StoreManagerInterface|MockObject
     */
    private StoreManagerInterface $storeManager;

    /**
     * @var Manager|MockObject
     */
    private Manager $moduleManager;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->resource = $this->createMock(ResourceConnection::class);
        $this->metadataPool = $this->createMock(MetadataPool::class);
        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->customerSession = $this->createPartialMock(CustomerSession::class, ['getCustomerGroupId']);

        $this->moduleManager = $this->createMock(Manager::class);
        $this->specialPriceBulkResolver = new SpecialPriceBulkResolver(
            $this->resource,
            $this->metadataPool,
            $this->customerSession,
            $this->storeManager,
            $this->moduleManager
        );
    }

    /**
     * @return void
     * @throws \Exception
     */
    public function testGenerateSpecialPriceMapNoCollection(): void
    {
        $this->assertEmpty($this->specialPriceBulkResolver->generateSpecialPriceMap(1, null));
    }

    public function testNoPriceQueryForAnEmptyCollection(): void
    {
        $collection = $this->createStub(AbstractCollection::class);
        $collection->method('getAllIds')->willReturn([]);
        $this->resource->expects(self::never())->method('getConnection');
        self::assertSame([], $this->specialPriceBulkResolver->generateSpecialPriceMap(1, $collection));
    }

    /**
     * @return array
     */
    public static function configurableProducts(): array
    {
        return ['with configurable products' => [true], 'without configurable products' => [false]];
    }

    /**
     * @param bool $configurable
     * @return void
     * @throws \Exception
     */
    #[DataProvider('configurableProducts')]
    public function testGenerateSpecialPriceMapCollection(bool $configurable): void
    {
        $this->moduleManager->expects(self::once())->method('isEnabled')
            ->with('Magento_ConfigurableProduct')->willReturn($configurable);
        $storeId = 2;
        $websiteId = 1;
        $product = $this->createMock(Product::class);

        $this->customerSession->expects($this->once())->method('getCustomerGroupId')->willReturn(1);
        
        // Mock store and website
        $store = $this->createMock(StoreInterface::class);
        $store->expects($this->once())->method('getWebsiteId')->willReturn($websiteId);
        $this->storeManager->expects($this->once())
            ->method('getStore')
            ->with($storeId)
            ->willReturn($store);
        
        $collection = $this->createPartialMock(AbstractCollection::class, ['getAllIds', 'getIterator']);
        $collection->expects($this->once())->method('getAllIds')->willReturn([1]);
        $collection->method('getIterator')->willReturn(new \ArrayIterator([$product]));

        $metadata = $this->createMock(EntityMetadataInterface::class);
        $metadata->expects($this->once())->method('getLinkField')->willReturn('row_id');
        $this->metadataPool->expects($this->once())
            ->method('getMetadata')
            ->with(ProductInterface::class)
            ->willReturn($metadata);
        
        // Mock Select object with SQL query verification
        $select = $this->createMock(Select::class);
        $select->expects($this->once())
            ->method('from')
            ->with(['e' => 'catalog_product_entity'])
            ->willReturnSelf();
        $select->expects($this->exactly($configurable ? 3 : 1))
            ->method('joinLeft')
            ->willReturnCallback(static function (array $table, string $condition) use ($select, $configurable) {
                if (isset($table['price'])) {
                    $id = $configurable ? 'COALESCE(link.product_id, e.entity_id)' : 'e.entity_id';
                    self::assertStringStartsWith('price.entity_id = ' . $id . ' AND', $condition);
                }
                return $select;
            });
        $select->expects($this->once())
            ->method('where')
            ->with('e.entity_id IN (?)', [1])
            ->willReturnSelf();
        $select->expects($this->once())
            ->method('columns')
            ->with([
                $configurable ? 'link.product_id' : 'e.entity_id AS product_id',
                '(price.final_price < price.price) AS hasSpecialPrice',
                'e.row_id AS identifier',
                'e.entity_id'
            ])
            ->willReturnSelf();
        
        // Mock DB connection
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->once())->method('select')->willReturn($select);
        $connection->expects($this->once())->method('fetchAll')->with($select)->willReturn([
            [
                'product_id' => 2,
                'hasSpecialPrice' => 1,
                'identifier' => 2,
                'entity_id' => 1
            ]
        ]);
        
        $this->resource->expects($this->once())->method('getConnection')->willReturn($connection);
        $this->resource->expects($this->exactly($configurable ? 4 : 2))
            ->method('getTableName')
            ->willReturnArgument(0);
        $result = $this->specialPriceBulkResolver->generateSpecialPriceMap($storeId, $collection);
        $expectedResult = [1 => true];
        $this->assertEquals($expectedResult, $result);
    }
}
