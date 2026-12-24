<?php
/**
 * Copyright 2017 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sitemap\Test\Unit\Model\Config\Backend;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Sitemap\Model\Config\Backend\Robots;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class RobotsTest extends TestCase
{
    use MockCreationTrait;

    /**
     * @var Robots
     */
    private $model;

    /**
     * @var Context|MockObject
     */
    private $contextMock;

    /**
     * @var Registry|MockObject
     */
    private $registryMock;

    /**
     * @var ScopeConfigInterface|MockObject
     */
    private $scopeConfigMock;

    /**
     * @var TypeListInterface|MockObject
     */
    private $cacheTypeListMock;

    /**
     * @var StoreManagerInterface|MockObject
     */
    private $storeManagerMock;

    protected function setUp(): void
    {
        $this->contextMock = $this->createMock(Context::class);

        $this->registryMock = $this->createMock(Registry::class);

        $this->scopeConfigMock = $this->createMock(ScopeConfigInterface::class);

        $this->cacheTypeListMock = $this->createMock(TypeListInterface::class);

        $this->storeManagerMock = $this->createMock(StoreManagerInterface::class);

        $objectManager = new ObjectManager($this);
        $this->model = $objectManager->getObject(
            Robots::class,
            [
                'context' => $this->contextMock,
                'registry' => $this->registryMock,
                'config' => $this->scopeConfigMock,
                'cacheTypeList' => $this->cacheTypeListMock,
                'storeManager' => $this->storeManagerMock
            ]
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
        $this->storeManagerMock->method('getWebsite')->with(5)->willReturn($website);
        $this->storeManagerMock->method('getStores')->willReturn([
            1 => $this->createMock(StoreInterface::class),
            2 => $this->createMock(StoreInterface::class),
            3 => $this->createMock(StoreInterface::class),
        ]);
        // In the admin, the current store is not the one whose robots.txt changes.
        $this->storeManagerMock->expects($this->never())->method('getStore');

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
