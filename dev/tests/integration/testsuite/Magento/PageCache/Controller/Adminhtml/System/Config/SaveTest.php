<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\PageCache\Controller\Adminhtml\System\Config;

use Magento\Backend\Observer\CollectCacheInvalidations;
use Magento\Backend\Observer\ReportCacheInvalidations;
use Magento\Framework\App\Cache\InvalidationCollector;
use Magento\Framework\App\Cache\Type\Config;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\Config\Data as EventConfig;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\MessageInterface;
use Magento\PageCache\Model\Cache\Type as PageCache;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Cache;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;

/**
 * Check the cache flags visible to the administrator after saving a section.
 */
#[AppArea('adminhtml'), DbIsolation(true), Cache(PageCache::TYPE_IDENTIFIER, true)]
class SaveTest extends AbstractBackendController
{
    /** @var string */
    protected $uri = 'backend/admin/system_config/save/section/trans_email';

    /** @var string */
    protected $resource = 'Magento_Config::config';

    /** @var string */
    protected $httpMethod = Http::METHOD_POST;

    /** @var TypeListInterface */
    private TypeListInterface $types;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->types = $this->_objectManager->get(TypeListInterface::class);
        $this->types->cleanType(Config::TYPE_IDENTIFIER);
        $this->types->cleanType(PageCache::TYPE_IDENTIFIER);
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        $this->types->cleanType(Config::TYPE_IDENTIFIER);
        $this->types->cleanType(PageCache::TYPE_IDENTIFIER);
        parent::tearDown();
    }

    /**
     * @param string $path
     * @param string $value
     * @param bool $expectWarning
     */
    #[DataProvider('settings')]
    public function testChangedSetting(string $path, string $value, bool $expectWarning): void
    {
        [$section, $group, $field] = explode('/', $path);
        $this->save($section, [$group => ['fields' => [$field => ['value' => $value]]]]);

        $config = $this->_objectManager->get(ScopeConfigInterface::class);
        self::assertSame($value, (string)$config->getValue($path));
        $this->assertInvalidations($expectWarning);
    }

    /**
     * @return array
     */
    public static function settings(): array
    {
        return [
            'admin session' => ['admin/security/session_lifetime', '7450', false],
            'CMS config directive' => ['trans_email/ident_sales/name', 'New sender', true],
            'check title' => ['payment/checkmo/title', 'Pay later', false],
            'tagged sitemap setting' => ['sitemap/search_engines/submission_robots', '1', false],
            'catalog page size' => ['catalog/frontend/grid_per_page', '48', true],
            'unclassified setting' => ['general/store_information/name', 'Store name', true]
        ];
    }

    /**
     * The old value still applies, even for a setting that normally needs a refresh.
     */
    public function testUnchangedSetting(): void
    {
        $this->_objectManager->get(WriterInterface::class)->save('catalog/frontend/grid_per_page', '36');
        $this->save('catalog', ['frontend' => ['fields' => ['grid_per_page' => ['value' => '36']]]]);
        $this->assertInvalidations(false);
    }

    /**
     * A form also posts unchanged values from config.xml when no database row exists.
     */
    public function testUnchangedImplicitDefault(): void
    {
        $path = 'catalog/frontend/grid_per_page';
        $this->_objectManager->get(WriterInterface::class)->delete($path);
        $this->save('catalog', ['frontend' => ['fields' => ['grid_per_page' => ['value' => '12']]]]);
        $this->assertInvalidations(false);
    }

    /**
     * The same no-op rule applies when single-store mode hides the scope selector.
     */
    #[AppIsolation(true)]
    public function testUnchangedImplicitDefaultInSingleStoreMode(): void
    {
        $writer = $this->_objectManager->get(WriterInterface::class);
        $writer->save('general/single_store_mode/enabled', '1');
        $this->_objectManager->get(ReinitableConfigInterface::class)->reinit();
        self::assertTrue($this->_objectManager->get(StoreManagerInterface::class)->isSingleStoreMode());
        $writer->delete('catalog/frontend/grid_per_page');
        $this->save('catalog', ['frontend' => ['fields' => ['grid_per_page' => ['value' => '12']]]]);
        $this->assertInvalidations(false);
    }

    /**
     * Cron backends write other config models. A time input is submitted as an array.
     */
    public function testSitemapScheduleIsUnchanged(): void
    {
        $writer = $this->_objectManager->get(WriterInterface::class);
        $writer->save('sitemap/generate/time', '02,00,00');
        $writer->save('sitemap/generate/frequency', 'D');
        $this->save('sitemap', ['generate' => ['fields' => [
            'time' => ['value' => ['02', '00', '00']],
            'frequency' => ['value' => 'D']
        ]]]);
        $this->assertInvalidations(false);
    }

    /**
     * Saving a new schedule changes the cron expression, without invalidating the storefront.
     */
    public function testSitemapScheduleIsReloaded(): void
    {
        $this->save('sitemap', ['generate' => ['fields' => [
            'time' => ['value' => ['03', '15', '00']],
            'frequency' => ['value' => 'D']
        ]]]);
        $config = $this->_objectManager->get(ScopeConfigInterface::class);
        self::assertSame('15 3 * * *', $config->getValue('crontab/default/jobs/sitemap_generate/schedule/cron_expr'));
        $this->assertInvalidations(false);
    }

    /**
     * When both keys are present the inherit checkbox wins over the submitted value.
     */
    public function testRestoreAnOverrideWithItsPreviousValue(): void
    {
        $path = 'general/store_information/name';
        $writer = $this->_objectManager->get(WriterInterface::class);
        $writer->save($path, 'Original store');
        $writer->save($path, 'Website store', ScopeInterface::SCOPE_WEBSITES, 1);
        $this->save('general', ['store_information' => ['fields' => [
            'name' => ['value' => 'Website store', 'inherit' => '1']
        ]]], 'base');

        $config = $this->_objectManager->get(ScopeConfigInterface::class);
        self::assertSame('Original store', $config->getValue($path, ScopeInterface::SCOPE_WEBSITE, 'base'));
        $this->assertInvalidations(true);
    }

    /**
     * Empty and filtered groups must not request a refresh.
     */
    public function testNoFields(): void
    {
        $this->save('general', ['unknown' => ['fields' => ['missing' => ['value' => 'noop']]]]);
        $this->assertInvalidations(false);
    }

    /**
     * One unclassified field is enough to keep the warning for a mixed save.
     */
    public function testMixedChanges(): void
    {
        $this->save('payment', ['checkmo' => ['fields' => [
            'title' => ['value' => 'Pay later'],
            'payable_to' => ['value' => 'Example Company']
        ]]]);
        $this->assertInvalidations(true);
    }

    /**
     * Restoring a website value must reload the inherited setting.
     */
    public function testRestoreWebsiteDefault(): void
    {
        $path = 'payment/checkmo/title';
        $writer = $this->_objectManager->get(WriterInterface::class);
        $writer->save($path, 'Default title');
        $writer->save($path, 'Website title', ScopeInterface::SCOPE_WEBSITES, 1);
        $this->save('payment', ['checkmo' => ['fields' => ['title' => ['inherit' => '1']]]], 'base');

        $config = $this->_objectManager->get(ScopeConfigInterface::class);
        self::assertSame('Default title', $config->getValue($path, ScopeInterface::SCOPE_WEBSITE, 'base'));
        $this->assertInvalidations(false);
    }

    /**
     * The delete transaction may already have succeeded when a later field fails validation.
     */
    public function testFailedSaveReloadsDeletedOverridesAndKeepsThePageWarning(): void
    {
        $path = 'sitemap/product/changefreq';
        $writer = $this->_objectManager->get(WriterInterface::class);
        $writer->save($path, 'monthly');
        $writer->save($path, 'daily', ScopeInterface::SCOPE_WEBSITES, 1);
        $this->getRequest()->setMethod(Http::METHOD_POST)
            ->setParams(['section' => 'sitemap', 'website' => 'base'])
            ->setPostValue(['groups' => ['product' => ['fields' => [
                'changefreq' => ['inherit' => '1'],
                'priority' => ['value' => '2']
            ]]]]);
        $this->dispatch('backend/admin/system_config/save');

        $this->assertSessionMessages(
            $this->containsEqual((string)__('Something went wrong while saving this configuration:')
                . ' ' . __('The priority must be between 0 and 1.')),
            MessageInterface::TYPE_ERROR
        );
        $config = $this->_objectManager->get(ScopeConfigInterface::class);
        self::assertSame('monthly', $config->getValue($path, ScopeInterface::SCOPE_WEBSITE, 'base'));
        $this->assertInvalidations(true);
    }

    /**
     * An extension can fail after the model has already saved a covered setting. Only the pages are uncertain then.
     */
    #[AppIsolation(true)]
    public function testFailingSaveObserverKeepsThePageWarning(): void
    {
        $observer = $this->createStub(ObserverInterface::class);
        $observer->method('execute')->willThrowException(new LocalizedException(__('Save observer failed.')));
        $this->_objectManager->addSharedInstance($observer, $observer::class);
        $this->_objectManager->get(EventConfig::class)->merge([
            'admin_system_config_save' => [['name' => 'failing_observer', 'instance' => $observer::class]]
        ]);
        $this->getRequest()->setMethod(Http::METHOD_POST)
            ->setParams(['section' => 'admin'])
            ->setPostValue(['groups' => ['security' => ['fields' => ['session_lifetime' => ['value' => '7450']]]]]);
        $this->dispatch('backend/admin/system_config/save');

        $this->assertSessionMessages($this->containsEqual('Save observer failed.'), MessageInterface::TYPE_ERROR);
        $config = $this->_objectManager->get(ScopeConfigInterface::class);
        self::assertSame('7450', (string)$config->getValue('admin/security/session_lifetime'));
        $this->assertInvalidations(true, false);
    }

    /**
     * The extension sees the pending flag immediately, and the later core observer contributes to the same report.
     */
    #[AppIsolation(true)]
    public function testDryRunIncludesExtensionAndPostdispatchRequestsWithoutConsumingFlags(): void
    {
        $om = $this->_objectManager;
        $deployment = $om->create(DeploymentConfig::class, [
            'overrideData' => ['cache' => ['automatic_invalidation' => ['mode' => 'dry-run']]]
        ]);
        $reports = [];
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('info')->willReturnCallback(
            static function ($message, array $context) use (&$reports): void {
                $reports[] = $context;
            }
        );
        $om->addSharedInstance(
            $om->create(CollectCacheInvalidations::class, ['deployment' => $deployment]),
            CollectCacheInvalidations::class
        );
        $om->addSharedInstance(
            $om->create(ReportCacheInvalidations::class, ['logger' => $logger, 'deployment' => $deployment]),
            ReportCacheInvalidations::class
        );
        $extension = $this->createStub(ObserverInterface::class);
        $extension->method('execute')->willReturnCallback(function (): void {
            $this->types->invalidate([PageCache::TYPE_IDENTIFIER, PageCache::TYPE_IDENTIFIER]);
            $this->assertInvalidations(true);
        });
        $om->addSharedInstance($extension, $extension::class);
        $om->get(EventConfig::class)->merge([
            'admin_system_config_save' => [['name' => 'extra_invalidation', 'instance' => $extension::class]]
        ]);

        $this->types->invalidate(PageCache::TYPE_IDENTIFIER);
        $this->save('trans_email', ['ident_sales' => ['fields' => ['name' => ['value' => 'Dry run']]]]);
        $this->assertInvalidations(true);
        self::assertCount(1, $reports);
        self::assertSame(1, $reports[0]['changed_path_count']);
        self::assertSame(
            ['requests' => 3, 'decision' => 'already_pending'],
            $reports[0]['plan']['types'][PageCache::TYPE_IDENTIFIER]
        );
        self::assertSame(
            ['requests' => 1, 'decision' => 'open_transaction'],
            $reports[0]['plan']['types'][Config::TYPE_IDENTIFIER]
        );
        self::assertSame([], $om->get(InvalidationCollector::class)->finish());
    }

    /**
     * A pending refresh requested by another operation must survive this save.
     */
    public function testPreserveExistingInvalidations(): void
    {
        $this->types->invalidate([Config::TYPE_IDENTIFIER, PageCache::TYPE_IDENTIFIER]);
        $this->save('admin', ['security' => ['fields' => ['session_lifetime' => ['value' => '7450']]]]);
        $this->assertInvalidations(true);
    }

    /**
     * @param string $section
     * @param array $groups
     * @param string|null $website
     */
    private function save(string $section, array $groups, ?string $website = null): void
    {
        $this->getRequest()->setMethod(Http::METHOD_POST)
            ->setParams(['section' => $section, 'website' => $website])
            ->setPostValue(['groups' => $groups, 'changed_paths' => []]);
        $this->dispatch('backend/admin/system_config/save');
        $this->assertSessionMessages(
            $this->containsEqual((string)__('You saved the configuration.')),
            MessageInterface::TYPE_SUCCESS
        );
    }

    /**
     * The configuration cache also holds data that depends on settings, for example the list of countries.
     *
     * @param bool $page
     * @param bool|null $config The same as for the page cache by default
     */
    private function assertInvalidations(bool $page, ?bool $config = null): void
    {
        $flags = $this->types->getInvalidated();
        self::assertSame($config ?? $page, isset($flags[Config::TYPE_IDENTIFIER]), 'Configuration');
        self::assertSame($page, isset($flags[PageCache::TYPE_IDENTIFIER]), 'Page cache');
    }
}
