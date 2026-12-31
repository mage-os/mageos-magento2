<?php
/**
 * Copyright 2017 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Robots\Test\Unit\Model\Config;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use Magento\Robots\Model\Config\Value;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\StoreResolver;
use Magento\Store\Model\Website;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ValueTest extends TestCase
{
    /**
     * @var Value
     */
    private $model;

    /**
     * @var Context|MockObject
     */
    private $context;

    /**
     * @var Registry|MockObject
     */
    private $registry;

    /**
     * @var ScopeConfigInterface|MockObject
     */
    private $scopeConfig;

    /**
     * @var TypeListInterface|MockObject
     */
    private $typeList;

    /**
     * @var StoreResolver|MockObject
     */
    private $storeResolver;

    /**
     * @var StoreManagerInterface|MockObject
     */
    private $storeManager;

    protected function setUp(): void
    {
        $this->context = $this->createMock(Context::class);

        $this->registry = $this->createMock(Registry::class);

        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);

        $this->typeList = $this->createMock(TypeListInterface::class);

        $this->storeResolver = $this->createMock(StoreResolver::class);

        $this->storeManager = $this->createMock(StoreManagerInterface::class);

        $this->model = new Value(
            $this->context,
            $this->registry,
            $this->scopeConfig,
            $this->typeList,
            $this->storeResolver,
            $this->storeManager
        );
    }

    /**
     * Check that getIdentities() returns the tag of every store that the saved scope covers
     *
     * @param string|null $scope
     * @param int $scopeId
     * @param string[] $expected
     */
    #[DataProvider('getIdentitiesDataProvider')]
    public function testGetIdentities(?string $scope, int $scopeId, array $expected): void
    {
        $website = $this->createMock(Website::class);
        $website->method('getStoreIds')->willReturn([2 => 2, 3 => 3]);
        $this->storeManager->method('getWebsite')->with(5)->willReturn($website);
        $this->storeManager->method('getStores')->willReturn([
            1 => $this->createMock(StoreInterface::class),
            2 => $this->createMock(StoreInterface::class),
            3 => $this->createMock(StoreInterface::class),
        ]);
        // In the admin, the current store is not the one whose robots.txt changes.
        $this->storeManager->expects($this->never())->method('getStore');

        $this->model->setScope($scope);
        $this->model->setScopeId($scopeId);

        $this->assertSame($expected, $this->model->getIdentities());
    }

    /**
     * @return array
     */
    public static function getIdentitiesDataProvider(): array
    {
        return [
            'default scope' => [
                ScopeConfigInterface::SCOPE_TYPE_DEFAULT,
                0,
                ['robots_1', 'robots_2', 'robots_3'],
            ],
            'no scope set' => [null, 0, ['robots_1', 'robots_2', 'robots_3']],
            'website scope' => [ScopeInterface::SCOPE_WEBSITES, 5, ['robots_2', 'robots_3']],
            'store scope' => [ScopeInterface::SCOPE_STORES, 3, ['robots_3']],
        ];
    }
}
