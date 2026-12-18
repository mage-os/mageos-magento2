<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Customer\Test\Unit\ViewModel;

use Magento\Customer\Block\CustomerData;
use Magento\Customer\ViewModel\Customer\Auth;
use Magento\Customer\ViewModel\CustomerDataPreview;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\State as AppState;
use Magento\Framework\App\View\Deployment\Version as DeploymentVersion;
use Magento\Framework\Translate\InlineInterface;
use Magento\Framework\View\Asset\File;
use Magento\Framework\View\Asset\File\NotFoundException;
use Magento\Framework\View\Asset\Repository as AssetRepository;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class CustomerDataPreviewTest extends TestCase
{
    private const VALIDITY_SCRIPT = "define([], function () {\n    return {};\n});";

    private const ASSET_PATH = 'frontend/Magento/luma/en_US/Magento_Customer/js/customer-data/storage-validity.js';

    /**
     * @var Auth&Stub
     */
    private $auth;

    /**
     * @var CustomerData&Stub
     */
    private $customerData;

    /**
     * @var StoreManagerInterface&Stub
     */
    private $storeManager;

    /**
     * @var DeploymentVersion&Stub
     */
    private $deploymentVersion;

    /**
     * @var InlineInterface&Stub
     */
    private $inlineTranslation;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->auth = $this->createStub(Auth::class);
        $this->customerData = $this->createStub(CustomerData::class);
        $this->customerData->method('getExpirableSectionNames')->willReturn(['cart', 'persistent']);
        $this->customerData->method('getExpirableSectionLifetime')->willReturn('60');
        $store = $this->createStub(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn('3');
        $store->method('getId')->willReturn('4');
        $this->storeManager = $this->createStub(StoreManagerInterface::class);
        $this->storeManager->method('getStore')->willReturn($store);
        $this->deploymentVersion = $this->createStub(DeploymentVersion::class);
        $this->deploymentVersion->method('getValue')->willReturn('1700000000');
        $this->inlineTranslation = $this->createStub(InlineInterface::class);
    }

    /**
     * @return void
     */
    public function testLoggedInCustomerGetsNoGuestGreeting(): void
    {
        $this->auth->method('isLoggedIn')->willReturn(true);
        $preview = $this->createPreview($this->createStub(AssetRepository::class));

        $this->assertTrue($preview->isLoggedIn());
        $this->assertFalse($preview->showsGuestGreeting());
    }

    /**
     * @return void
     */
    public function testGuestGetsGuestGreeting(): void
    {
        $this->auth->method('isLoggedIn')->willReturn(false);
        $this->inlineTranslation->method('isAllowed')->willReturn(false);
        $preview = $this->createPreview($this->createStub(AssetRepository::class));

        $this->assertFalse($preview->isLoggedIn());
        $this->assertTrue($preview->showsGuestGreeting());
    }

    /**
     * With inline translation the welcome message stays only in the Knockout binding, editable once.
     *
     * @return void
     */
    public function testNoGuestGreetingWithInlineTranslation(): void
    {
        $this->auth->method('isLoggedIn')->willReturn(false);
        $this->inlineTranslation->method('isAllowed')->willReturn(true);

        $this->assertFalse($this->createPreview($this->createStub(AssetRepository::class))->showsGuestGreeting());
    }

    /**
     * @return void
     */
    public function testNoScriptWhenTheRulesCannotBeRead(): void
    {
        $asset = $this->createStub(File::class);
        $asset->method('getPath')->willReturn(self::ASSET_PATH);
        $asset->method('getContent')->willThrowException(new NotFoundException('missing'));
        $assetRepository = $this->createStub(AssetRepository::class);
        $assetRepository->method('createAsset')->willReturn($asset);
        $cache = $this->createMock(ConfigCache::class);
        $cache->method('load')->willReturn(false);
        $cache->expects($this->never())->method('save');

        $this->assertSame('', $this->createPreview($assetRepository, $cache)->getScript('return;'));
    }

    /**
     * @return void
     */
    public function testScriptInlinesTheRulesWithCustomerDataSettings(): void
    {
        $this->auth->method('isLoggedIn')->willReturn(false);
        $this->auth->method('getCustomerShareScope')->willReturn(0);
        $assetRepository = $this->createMock(AssetRepository::class);
        $assetRepository->expects($this->once())
            ->method('createAsset')
            ->with('Magento_Customer::js/customer-data/storage-validity.js')
            ->willReturn($this->createAsset());

        $script = $this->createPreview($assetRepository)->getScript('var body = 1;');

        $this->assertStringContainsString(
            "    try {\n        (function (define) {\n" . self::VALIDITY_SCRIPT . "\n",
            $script
        );
        $this->assertStringContainsString("}));\nvar body = 1;\n    } catch (e) {", $script);
        $this->assertStringContainsString(
            '}({"isLoggedIn":0,"customerShare":"0","expirableSectionNames":["cart","persistent"],'
            . '"expirableSectionLifetime":60,"websiteId":3,"storeId":4}));',
            $script
        );
    }

    /**
     * On a cache miss the rules are read once and cached under the asset path and static content version.
     *
     * @return void
     */
    public function testRulesAreCachedPerDeployment(): void
    {
        $assetRepository = $this->createStub(AssetRepository::class);
        $assetRepository->method('createAsset')->willReturn($this->createAsset());
        $cacheKey = 'customer_data_preview_' . sha1(self::ASSET_PATH . '|1700000000');
        $cache = $this->createMock(ConfigCache::class);
        $cache->expects($this->once())->method('load')->with($cacheKey)->willReturn(false);
        $cache->expects($this->once())->method('save')->with(self::VALIDITY_SCRIPT, $cacheKey);

        $script = $this->createPreview($assetRepository, $cache)->getScript('');

        $this->assertStringContainsString(self::VALIDITY_SCRIPT, $script);
    }

    /**
     * On a cache hit the asset is not read, so its preprocessors do not run.
     *
     * @return void
     */
    public function testCachedRulesAreUsedWithoutReadingTheAsset(): void
    {
        $asset = $this->createMock(File::class);
        $asset->method('getPath')->willReturn(self::ASSET_PATH);
        $asset->expects($this->never())->method('getContent');
        $assetRepository = $this->createStub(AssetRepository::class);
        $assetRepository->method('createAsset')->willReturn($asset);
        $cache = $this->createMock(ConfigCache::class);
        $cache->expects($this->once())
            ->method('load')
            ->willReturn('define([], function () { return {cached: 1}; });');
        $cache->expects($this->never())->method('save');

        $script = $this->createPreview($assetRepository, $cache)->getScript('');

        $this->assertStringContainsString('return {cached: 1};', $script);
    }

    /**
     * In developer mode the file is read on every page, so that changes to it show without a cache flush.
     *
     * @return void
     */
    public function testDeveloperModeBypassesTheCache(): void
    {
        $assetRepository = $this->createStub(AssetRepository::class);
        $assetRepository->method('createAsset')->willReturn($this->createAsset());
        $cache = $this->createMock(ConfigCache::class);
        $cache->expects($this->never())->method('load');
        $cache->expects($this->never())->method('save');

        $script = $this->createPreview($assetRepository, $cache, AppState::MODE_DEVELOPER)->getScript('');

        $this->assertStringContainsString(self::VALIDITY_SCRIPT, $script);
    }

    /**
     * @return File&Stub
     */
    private function createAsset(): File
    {
        $asset = $this->createStub(File::class);
        $asset->method('getPath')->willReturn(self::ASSET_PATH);
        $asset->method('getContent')->willReturn(self::VALIDITY_SCRIPT);

        return $asset;
    }

    /**
     * @param AssetRepository $assetRepository
     * @param ConfigCache|null $cache
     * @param string $mode
     * @return CustomerDataPreview
     */
    private function createPreview(
        AssetRepository $assetRepository,
        ?ConfigCache $cache = null,
        string $mode = AppState::MODE_PRODUCTION
    ): CustomerDataPreview {
        if ($cache === null) {
            $cache = $this->createStub(ConfigCache::class);
            $cache->method('load')->willReturn(false);
        }
        $appState = $this->createStub(AppState::class);
        $appState->method('getMode')->willReturn($mode);

        return new CustomerDataPreview(
            $this->auth,
            $this->customerData,
            $this->storeManager,
            $assetRepository,
            $cache,
            $this->deploymentVersion,
            $appState,
            $this->inlineTranslation
        );
    }
}
