<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\PageCache\Observer;

use Magento\Framework\App\Cache\InvalidationCollector;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\PageCache\Model\Cache\SoftRefresh;
use Magento\PageCache\Model\Cache\Type;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Cache;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Save real Admin forms. The refresh itself needs PHP-FPM and is replaced here.
 */
#[AppArea('adminhtml'), AppIsolation(true), DbIsolation(true), Cache(Type::TYPE_IDENTIFIER, true)]
class SoftRefreshAfterAdminSaveTest extends AbstractBackendController
{
    /** @var array Cache types of each refresh */
    private array $refreshed = [];

    /** @var TypeListInterface */
    private TypeListInterface $types;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $softRefresh = $this->createStub(SoftRefresh::class);
        $softRefresh->method('refresh')->willReturnCallback(function (array $types): bool {
            $this->refreshed[] = $types;
            return true;
        });
        // The test itself runs in a transaction.
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('getTransactionLevel')->willReturn(0);
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $this->_objectManager->addSharedInstance(
            $this->_objectManager->create(
                SoftRefreshAfterAdminSave::class,
                ['softRefresh' => $softRefresh, 'resource' => $resource]
            ),
            SoftRefreshAfterAdminSave::class
        );
        $this->types = $this->_objectManager->get(TypeListInterface::class);
        $this->types->cleanType(Type::TYPE_IDENTIFIER);
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->types->cleanType(Type::TYPE_IDENTIFIER);
        $this->_objectManager->removeSharedInstance(SoftRefreshAfterAdminSave::class);
        parent::tearDown();
    }

    /**
     * @param string $uri
     * @param array $data
     * @param bool $refreshed
     * @param bool $notice
     */
    #[DataProvider('getForms')]
    public function testForm(string $uri, array $data, bool $refreshed, bool $notice): void
    {
        $this->save($uri, $data);

        $this->assertCount($refreshed ? 1 : 0, $this->refreshed);
        $this->assertSame($notice, isset($this->types->getInvalidated()[Type::TYPE_IDENTIFIER]));
    }

    /**
     * @return array
     */
    public static function getForms(): array
    {
        $config = static fn (string $group, string $field, string $value): array => [
            'groups' => [$group => ['fields' => [$field => ['value' => $value]]]],
        ];
        return [
            'design configuration' => [
                'theme/design_config/save',
                ['scope' => 'default', 'scope_id' => 0, 'footer_copyright' => 'New copyright'],
                true,
                false,
            ],
            'widget' => [
                'admin/widget_instance/save/code/cms_page_link/theme_id/1',
                ['title' => 'Link', 'store_ids' => [0], 'sort_order' => 0, 'parameters' => ['page_id' => 1]],
                true,
                false,
            ],
            'listed setting' => [
                'admin/system_config/save/section/catalog',
                $config('frontend', 'grid_per_page', '48'),
                true,
                false,
            ],
            'price setting' => [
                'admin/system_config/save/section/tax',
                $config('display', 'type', '2'),
                false,
                true,
            ],
        ];
    }

    public function testOlderNoticeStays(): void
    {
        $this->types->invalidate(Type::TYPE_IDENTIFIER);
        $this->save(
            'admin/system_config/save/section/catalog',
            ['groups' => ['frontend' => ['fields' => ['grid_per_page' => ['value' => '48']]]]]
        );

        $this->assertCount(1, $this->refreshed);
        $this->assertArrayHasKey(Type::TYPE_IDENTIFIER, $this->types->getInvalidated());
    }

    /**
     * Off by default
     */
    public function testNothingIsCollectedWithoutTheSetting(): void
    {
        $this->assertNull($this->_objectManager->get(DeploymentConfig::class)->get('cache/soft_refresh'));
        $this->dispatchForm(
            'admin/system_config/save/section/catalog',
            ['groups' => ['frontend' => ['fields' => ['grid_per_page' => ['value' => '48']]]]]
        );

        $this->assertSame([], $this->refreshed);
        $this->assertArrayHasKey(Type::TYPE_IDENTIFIER, $this->types->getInvalidated());
    }

    /**
     * Save a form as if soft refresh was turned on
     *
     * @param string $uri
     * @param array $data
     */
    private function save(string $uri, array $data): void
    {
        $this->_objectManager->get(InvalidationCollector::class)->start();
        $this->dispatchForm($uri, $data);
    }

    /**
     * @param string $uri
     * @param array $data
     */
    private function dispatchForm(string $uri, array $data): void
    {
        $this->getRequest()->setMethod(Http::METHOD_POST)->setPostValue($data);
        $this->getRequest()->setParams($data);
        $this->dispatch('backend/' . $uri);
        $this->assertSessionMessages($this->isEmpty(), MessageInterface::TYPE_ERROR);
    }
}
