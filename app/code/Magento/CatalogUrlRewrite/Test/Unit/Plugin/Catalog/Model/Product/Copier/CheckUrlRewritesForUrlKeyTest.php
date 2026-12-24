<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogUrlRewrite\Test\Unit\Plugin\Catalog\Model\Product\Copier;

use Magento\Catalog\Api\Data\ProductExtensionInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Copier\UrlKeyAvailability;
use Magento\CatalogUrlRewrite\Model\ProductUrlPathGenerator;
use Magento\CatalogUrlRewrite\Plugin\Catalog\Model\Product\Copier\CheckUrlRewritesForUrlKey;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use Magento\Store\Model\StoreResolver\GetStoresListByWebsiteIds;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class CheckUrlRewritesForUrlKeyTest extends TestCase
{
    use MockCreationTrait;

    /**
     * @var ProductUrlPathGenerator|Stub
     */
    private $productUrlPathGenerator;

    /**
     * @var UrlFinderInterface|MockObject
     */
    private $urlFinder;

    /**
     * @var CheckUrlRewritesForUrlKey
     */
    private $plugin;

    protected function setUp(): void
    {
        $this->productUrlPathGenerator = $this->createStub(ProductUrlPathGenerator::class);
        $this->productUrlPathGenerator->method('getUrlPathWithSuffix')
            ->willReturnCallback(static fn (...$arguments): string => 'key-1'
                . ($arguments[1] === 2 ? '.htm' : '.html'));
        $this->urlFinder = $this->createMock(UrlFinderInterface::class);
        $getStoresList = $this->createStub(GetStoresListByWebsiteIds::class);
        $getStoresList->method('execute')->willReturnMap([[[1], ['1', '2', '3']]]);
        $this->plugin = new CheckUrlRewritesForUrlKey(
            $this->productUrlPathGenerator,
            $this->urlFinder,
            $getStoresList
        );
    }

    public function testKeepsUnavailableResultWithoutLookup(): void
    {
        $this->urlFinder->expects($this->never())->method('findAllByData');

        $this->assertFalse(
            $this->plugin->afterIsAvailable(
                $this->createStub(UrlKeyAvailability::class),
                false,
                $this->createDuplicate(0, null)
            )
        );
    }

    /**
     * @param int $storeId
     * @param int|null $duplicateId
     * @param array $lookups Expected filters with the rewrites each of them finds
     * @param bool $expected
     * @return void
     */
    #[DataProvider('rewritesDataProvider')]
    public function testChecksRequestPathsPerStore(
        int $storeId,
        ?int $duplicateId,
        array $lookups,
        bool $expected
    ): void {
        $serializer = $this->createStub(Json::class);
        $filters = [];
        $this->urlFinder->method('findAllByData')
            ->willReturnCallback(static function (array $filter) use (&$filters, $lookups, $serializer): array {
                $rewrites = $lookups[count($filters)][1] ?? [];
                $filters[] = $filter;

                return array_map(static fn (array $data) => new UrlRewrite($data, $serializer), $rewrites);
            });

        $this->assertSame(
            $expected,
            $this->plugin->afterIsAvailable(
                $this->createStub(UrlKeyAvailability::class),
                true,
                $this->createDuplicate($storeId, $duplicateId)
            )
        );
        $this->assertSame(array_column($lookups, 0), $filters);
    }

    /**
     * @return array
     */
    public static function rewritesDataProvider(): array
    {
        $html = [UrlRewrite::REQUEST_PATH => 'key-1.html', UrlRewrite::STORE_ID => [1, 3]];
        $htm = [UrlRewrite::REQUEST_PATH => 'key-1.htm', UrlRewrite::STORE_ID => [2]];

        return [
            'no rewrites, one lookup per suffix' => [0, null, [[$html, []], [$htm, []]], true],
            'custom redirect in a store' => [
                0,
                null,
                [[$html, [self::rewrite('key-1.html', 1, 'custom', 0)]]],
                false,
            ],
            'path that only the database treats as equal' => [
                0,
                null,
                [[$html, [self::rewrite('kéy-1.HTML ', 1, 'custom', 0)]]],
                false,
            ],
            'category with the same path' => [
                0,
                null,
                [[$html, []], [$htm, [self::rewrite('key-1.htm', 2, 'category', 5)]]],
                false,
            ],
            'historical redirect of another product' => [
                0,
                null,
                [[$html, [self::rewrite('key-1.html', 3, 'product', 7)]]],
                false,
            ],
            'store scope checks only that store' => [
                2,
                10,
                [[$htm, [self::rewrite('key-1.htm', 2, 'cms-page', 3)]]],
                false,
            ],
            'own rewrite of the duplicate' => [
                2,
                10,
                [[$htm, [self::rewrite('key-1.htm', 2, 'product', 10)]]],
                true,
            ],
        ];
    }

    /**
     * @param string $requestPath
     * @param int $storeId
     * @param string $entityType
     * @param int $entityId
     * @return array
     */
    private static function rewrite(string $requestPath, int $storeId, string $entityType, int $entityId): array
    {
        return [
            UrlRewrite::REQUEST_PATH => $requestPath,
            UrlRewrite::STORE_ID => $storeId,
            UrlRewrite::ENTITY_TYPE => $entityType,
            UrlRewrite::ENTITY_ID => $entityId,
        ];
    }

    public function testUsesStoreIdsOfDuplicateWithWebsiteData(): void
    {
        $duplicate = $this->createMock(Product::class);
        $duplicate->method('getStoreId')->willReturn(0);
        $duplicate->method('getId')->willReturn(null);
        $duplicate->method('hasData')->willReturnMap([['store_ids', false], ['website_ids', true]]);
        $duplicate->expects($this->once())->method('getStoreIds')->willReturn(['2']);
        $duplicate->expects($this->never())->method('getExtensionAttributes');
        $this->urlFinder->expects($this->once())
            ->method('findAllByData')
            ->with([UrlRewrite::REQUEST_PATH => 'key-1.htm', UrlRewrite::STORE_ID => [2]])
            ->willReturn([]);

        $this->assertTrue(
            $this->plugin->afterIsAvailable($this->createStub(UrlKeyAvailability::class), true, $duplicate)
        );
    }

    /**
     * @param int $storeId
     * @param int|null $id
     * @return Product
     */
    private function createDuplicate(int $storeId, ?int $id): Product
    {
        $extensionAttributes = $this->createPartialMockWithReflection(
            ProductExtensionInterface::class,
            ['getWebsiteIds']
        );
        $extensionAttributes->expects($this->atMost(1))->method('getWebsiteIds')->willReturn(['1']);
        $duplicate = $this->createMock(Product::class);
        $duplicate->method('getStoreId')->willReturn($storeId);
        $duplicate->method('getId')->willReturn($id);
        $duplicate->method('hasData')->willReturn(false);
        $duplicate->method('getExtensionAttributes')->willReturn($extensionAttributes);
        $duplicate->expects($this->never())->method('getStoreIds');
        $duplicate->expects($this->never())->method('getWebsiteIds');

        return $duplicate;
    }
}
