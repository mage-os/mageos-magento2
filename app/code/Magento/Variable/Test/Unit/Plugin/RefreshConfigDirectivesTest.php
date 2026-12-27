<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Variable\Test\Unit\Plugin;

use Magento\Config\Model\Config;
use Magento\Config\Model\ResourceModel\Config\Data;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Variable\Model\Config\CacheIdentity;
use Magento\Variable\Model\Source\Variables;
use Magento\Variable\Model\Variable\CacheInvalidator;
use Magento\Variable\Model\Variable\CacheTagCollector;
use Magento\Variable\Plugin\RefreshConfigDirectives;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Check the store boundary and failure paths without relying on submitted form values.
 */
class RefreshConfigDirectivesTest extends TestCase
{
    private const NAME = 'trans_email/ident_sales/name';
    private const EMAIL = 'trans_email/ident_sales/email';

    #[DataProvider('saves')]
    public function testOnlyChangedValuesInScopeAreBatched(array $scope, array $storeIds, bool $fails): void
    {
        $subject = $this->createPartialMock(Config::class, ['save']);
        $subject->setData($scope + ['section' => 'trans_email', 'groups' => ['ident_sales' => []]]);
        $saved = false;
        $subject->expects(self::once())->method('save')->willReturnCallback(
            static function () use (&$saved, $fails, $subject) {
                $saved = true;
                if ($fails) {
                    throw new \RuntimeException('Failure after a committed delete');
                }
                return $subject;
            }
        );
        $deployment = $this->createStub(DeploymentConfig::class);
        $deployment->method('get')->willReturn(true);
        $collector = new CacheTagCollector($deployment);
        $variables = $this->createStub(Variables::class);
        $variables->method('getAvailableVars')
            ->willReturn([self::NAME, self::EMAIL, 'general/store_information/hours']);
        $views = [];
        foreach ([1 => 4, 2 => 4, 3 => 5] as $id => $websiteId) {
            $view = $this->createStub(StoreInterface::class);
            $view->method('getId')->willReturn($id);
            $view->method('getWebsiteId')->willReturn($websiteId);
            $views[$id] = $view;
        }
        $stores = $this->createMock(StoreManagerInterface::class);
        if (isset($scope['store'])) {
            $stores->expects(self::never())->method('getStores');
            $stores->expects(self::once())->method('getStore')->with('example')->willReturn($views[1]);
        } else {
            $stores->expects(self::once())->method('getStores')->willReturn($views);
        }
        if (isset($scope['website'])) {
            $website = $this->createStub(WebsiteInterface::class);
            $website->method('getId')->willReturn(4);
            $stores->expects(self::once())->method('getWebsite')->with('base')->willReturn($website);
        }
        $config = $this->createMock(ReinitableConfigInterface::class);
        $config->expects(self::exactly(count($storeIds) * 4))->method('getValue')->willReturnCallback(
            static function ($path, $scopeType, $id) use (&$saved, $storeIds) {
                self::assertContains($id, $storeIds);
                self::assertContains($path, [self::NAME, self::EMAIL]);
                self::assertSame(ScopeInterface::SCOPE_STORE, $scopeType);
                // The second store has a more specific override.
                return $saved && $id !== 2 ? 'new' : 'old';
            }
        );
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('getTransactionLevel')->willReturn(0);
        $resource = $this->createStub(Data::class);
        $resource->method('getConnection')->willReturn($connection);
        $tags = [];
        foreach (array_diff($storeIds, [2]) as $id) {
            $tags[] = $collector->getConfigTag(self::NAME, $id);
            $tags[] = $collector->getConfigTag(self::EMAIL, $id);
        }
        $invalidator = $this->createMock(CacheInvalidator::class);
        $invalidator->expects(self::once())->method('clean')->with(new CacheIdentity($tags));
        $plugin = new RefreshConfigDirectives($collector, $variables, $stores, $config, $resource, $invalidator);
        if ($fails) {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('Failure after a committed delete');
        }
        self::assertSame($subject, $plugin->aroundSave($subject, $subject->save(...)));
    }

    public static function saves(): array
    {
        return [
            'default' => [[], [1, 2, 3], false],
            'website' => [['website' => 'base'], [1, 2], false],
            'store' => [['store' => 'example'], [1], false],
            'partial save' => [['website' => 'base'], [1, 2], true]
        ];
    }

    public function testDisabledSkipsAllDependencyLookups(): void
    {
        $subject = $this->createPartialMock(Config::class, ['save']);
        $subject->expects(self::once())->method('save')->willReturnSelf();
        $subject->setData(['section' => 'trans_email', 'groups' => ['ident_sales' => []]]);
        $deployment = $this->createStub(DeploymentConfig::class);
        $deployment->method('get')->willReturn('false');
        $variables = $this->createMock(Variables::class);
        $variables->expects(self::never())->method('getAvailableVars');
        $stores = $this->createMock(StoreManagerInterface::class);
        $stores->expects(self::never())->method('getStores');
        $plugin = new RefreshConfigDirectives(
            new CacheTagCollector($deployment),
            $variables,
            $stores,
            $this->createStub(ReinitableConfigInterface::class),
            $this->createStub(Data::class),
            $this->createStub(CacheInvalidator::class)
        );
        self::assertSame($subject, $plugin->aroundSave($subject, $subject->save(...)));
    }
}
