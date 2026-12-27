<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Config\Test\Unit\Model;

use Magento\Config\Model\Config;
use Magento\Config\Model\Config\Loader;
use Magento\Config\Model\Config\Reader\Source\Deployed\SettingChecker;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Config\Model\Config\Structure\Element\Group;
use Magento\Config\Model\Config\Structure\Reader;
use Magento\Config\Model\ConfigCacheUpdater;
use Magento\Framework\App\Config\ConfigSave;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\App\Config\ValueFactory;
use Magento\Framework\App\ScopeInterface;
use Magento\Framework\App\ScopeResolverInterface;
use Magento\Framework\App\ScopeResolverPool;
use Magento\Framework\DB\Transaction;
use Magento\Framework\DB\TransactionFactory;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\MessageQueue\PoisonPill\PoisonPillPutInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use Magento\Store\Model\ScopeTypeNormalizer;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ConfigTest extends TestCase
{
    use MockCreationTrait;

    /**
     * @var Config
     */
    private $model;

    /**
     * @var ManagerInterface|MockObject
     */
    private $eventManagerMock;

    /**
     * @var Reader|MockObject
     */
    private $structureReaderMock;

    /**
     * @var TransactionFactory|MockObject
     */
    private $transFactoryMock;

    /**
     * @var ReinitableConfigInterface|MockObject
     */
    private $appConfigMock;

    /**
     * @var Loader|MockObject
     */
    private $configLoaderMock;

    /**
     * @var ValueFactory|MockObject
     */
    private $dataFactoryMock;

    /**
     * @var StoreManagerInterface|MockObject
     */
    private $storeManager;

    /**
     * @var Structure|MockObject
     */
    private $configStructure;

    /**
     * @var SettingChecker|MockObject
     */
    private $settingsChecker;

    /**
     * @var ScopeResolverPool|MockObject
     */
    private $scopeResolverPool;

    /**
     * @var ScopeResolverInterface|MockObject
     */
    private $scopeResolver;

    /**
     * @var ScopeInterface|MockObject
     */
    private $scope;

    /**
     * @var ScopeTypeNormalizer|MockObject
     */
    private $scopeTypeNormalizer;

    /**
     * @var ConfigCacheUpdater|MockObject
     */
    private $cacheUpdater;

    /**
     * @var ObjectManager
     */
    private $objectManager;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->objectManager = new ObjectManager($this);
        $this->eventManagerMock = $this->createMock(ManagerInterface::class);
        $this->structureReaderMock = $this->createPartialMockWithReflection(
            Reader::class,
            ['getConfiguration']
        );
        $this->configStructure = $this->createMock(Structure::class);

        $this->structureReaderMock->expects(
            $this->any()
        )->method(
            'getConfiguration'
        )->willReturn(
            $this->configStructure
        );

        $this->transFactoryMock = $this->createPartialMockWithReflection(
            TransactionFactory::class,
            ['addObject', 'create']
        );
        $this->appConfigMock = $this->createMock(ReinitableConfigInterface::class);
        $this->configLoaderMock = $this->createPartialMock(
            Loader::class,
            ['getConfigByPath']
        );
        $this->dataFactoryMock = $this->createMock(ValueFactory::class);

        $this->storeManager = $this->createMock(StoreManagerInterface::class);

        $this->settingsChecker = $this
            ->createMock(SettingChecker::class);

        $this->scopeResolverPool = $this->createMock(ScopeResolverPool::class);
        $this->scopeResolver = $this->createMock(ScopeResolverInterface::class);
        $this->scopeResolverPool->method('get')
            ->willReturn($this->scopeResolver);
        $this->scope = $this->createMock(ScopeInterface::class);
        $this->scopeResolver->method('getScope')
            ->willReturn($this->scope);

        $this->scopeTypeNormalizer = $this->createMock(ScopeTypeNormalizer::class);

        $stubPillPut = $this->createMock(PoisonPillPutInterface::class);
        $this->cacheUpdater = $this->createMock(ConfigCacheUpdater::class);

        $this->model = new Config(
            $this->appConfigMock,
            $this->eventManagerMock,
            $this->configStructure,
            $this->transFactoryMock,
            $this->configLoaderMock,
            $this->dataFactoryMock,
            $this->storeManager,
            $this->settingsChecker,
            [],
            $this->scopeResolverPool,
            $this->scopeTypeNormalizer,
            $stubPillPut,
            $this->cacheUpdater
        );
    }

    /**
     * @return void
     */
    public function testSaveDoesNotDoAnythingIfGroupsAreNotPassed(): void
    {
        $this->appConfigMock->expects($this->never())
            ->method('reinit');
        $this->configLoaderMock->expects($this->never())->method('getConfigByPath');
        $this->model->save();
    }

    /**
     * @return void
     */
    public function testSaveEmptiesNonSetArguments(): void
    {
        $this->appConfigMock->expects($this->never())
            ->method('reinit');
        $this->structureReaderMock->expects($this->never())->method('getConfiguration');
        $this->assertNull($this->model->getSection());
        $this->assertNull($this->model->getWebsite());
        $this->assertNull($this->model->getStore());
        $this->model->save();
        $this->assertSame('', $this->model->getSection());
        $this->assertSame('', $this->model->getWebsite());
        $this->assertSame('', $this->model->getStore());
    }

    /**
     * @return void
     */
    public function testSaveToCheckAdminSystemConfigChangedSectionEvent(): void
    {
        $this->appConfigMock->expects($this->exactly(2))
            ->method('reinit');
        $transactionMock = $this->createMock(Transaction::class);

        $this->transFactoryMock->expects($this->any())->method('create')->willReturn($transactionMock);

        $this->configLoaderMock->expects($this->any())->method('getConfigByPath')->willReturn([]);

        $this->eventManagerMock
            ->method('dispatch')
            ->willReturnCallback(function ($arg1, $arg2) {
                if ($arg1== 'admin_system_config_changed_section_' &&
                    (array_key_exists('website', $arg2) || array_key_exists('store', $arg2))) {
                    return null;
                }
            });

        $this->model->setGroups(['1' => ['data']]);
        $this->model->save();
    }

    /**
     * @return void
     */
    public function testDoNotSaveReadOnlyFields(): void
    {
        $this->appConfigMock->expects($this->exactly(2))
            ->method('reinit');
        $transactionMock = $this->createMock(Transaction::class);
        $this->transFactoryMock->expects($this->any())->method('create')->willReturn($transactionMock);

        $this->settingsChecker->expects($this->any())->method('isReadOnly')->willReturn(true);
        $this->configLoaderMock->expects($this->any())->method('getConfigByPath')->willReturn([]);

        $this->model->setGroups(['1' => ['fields' => ['key' => ['data']]]]);
        $this->model->setSection('section');

        $group = $this->createMock(Group::class);
        $group->method('getPath')->willReturn('section/1');

        $field = $this->createMock(Field::class);
        $field->method('getGroupPath')->willReturn('section/1');
        $field->method('getId')->willReturn('key');

        $this->configStructure
            ->method('getElement')
            ->willReturnCallback(fn($param) => match ([$param]) {
                ['section/1'] => $group,
                ['section/1/key'] => $field
            });

        $backendModel = $this->createPartialMock(
            Value::class,
            ['addData']
        );
        $this->dataFactoryMock->expects($this->any())->method('create')->willReturn($backendModel);

        $this->transFactoryMock->expects($this->never())->method('addObject');
        $backendModel->expects($this->never())->method('addData');

        $this->model->save();
    }

    /**
     * @return void
     */
    public function testSaveToCheckScopeDataSet(): void
    {
        $this->appConfigMock->expects($this->exactly(2))
            ->method('reinit');
        $transactionMock = $this->createMock(Transaction::class);
        $this->transFactoryMock->expects($this->any())->method('create')->willReturn($transactionMock);

        $this->configLoaderMock->expects($this->any())->method('getConfigByPath')->willReturn([]);

        $this->eventManagerMock
            ->method('dispatch')
            ->willReturnCallback(function ($arg1, $arg2) {
                if ($arg1== 'admin_system_config_changed_section_' &&
                    (array_key_exists('website', $arg2) || array_key_exists('store', $arg2))) {
                    return null;
                }
            });

        $group = $this->createMock(Group::class);
        $group->method('getPath')->willReturn('section/1');

        $field = $this->createMock(Field::class);
        $field->method('getGroupPath')->willReturn('section/1');
        $field->method('getId')->willReturn('key');

        $this->configStructure
            ->method('getElement')
            ->willReturnCallback(fn($param) => match ([$param]) {
                ['section/1'] => $group,
                ['section/1/key'] => $field
            });

        $this->scopeResolver->expects($this->atLeastOnce())
            ->method('getScope')
            ->with('1')
            ->willReturn($this->scope);
        $this->scope->expects($this->atLeastOnce())
            ->method('getScopeType')
            ->willReturn('website');
        $this->scope->expects($this->atLeastOnce())
            ->method('getId')
            ->willReturn(1);
        $this->scope->expects($this->atLeastOnce())
            ->method('getCode')
            ->willReturn('website_code');
        $this->scopeTypeNormalizer->expects($this->atLeastOnce())
            ->method('normalize')
            ->with('website')
            ->willReturn('websites');
        $website = $this->createMock(Website::class);
        $this->storeManager->expects($this->any())->method('getWebsites')->willReturn([$website]);
        $this->storeManager->expects($this->any())->method('isSingleStoreMode')->willReturn(true);

        $this->model->setWebsite('1');
        $this->model->setSection('section');
        $this->model->setGroups(['1' => ['fields' => ['key' => ['data']]]]);

        $backendModel = $this->createPartialMockWithReflection(
            Value::class,
            ['setPath', 'addData', '__sleep', '__wakeup']
        );
        $backendModel->expects($this->once())
            ->method('addData')
            ->with([
                'field' => 'key',
                'groups' => [1 => ['fields' => ['key' => ['data']]]],
                'group_id' => null,
                'scope' => 'websites',
                'scope_id' => 1,
                'scope_code' => 'website_code',
                'field_config' => null,
                'fieldset_data' => ['key' => null]
            ]);
        $backendModel->expects($this->once())
            ->method('setPath')
            ->with('section/1/key')
            ->willReturn($backendModel);

        $this->dataFactoryMock->expects($this->any())->method('create')->willReturn($backendModel);

        $this->model->save();
    }

    /**
     * The tags have to be collected before the reload replaces the old value, and purged after it.
     */
    public function testUpdateCachesAfterReload(): void
    {
        $steps = [];
        $value = $this->prepareSave($steps);
        $this->eventManagerMock->method('dispatch')->willReturnCallback(static function () use (&$steps): void {
            $steps[] = 'section event';
        });
        $this->cacheUpdater->expects($this->once())->method('getTags')->with(['section/1/key' => $value])
            ->willReturnCallback(static function () use (&$steps): array {
                self::assertTrue(ConfigSave::isReloadPending());
                $steps[] = 'collect tags';
                return ['section/1/key' => ['tag']];
            });
        $this->cacheUpdater->expects($this->once())->method('update')
            ->with(['section/1/key'], ['section/1/key' => ['tag']])
            ->willReturnCallback(static function () use (&$steps): void {
                $steps[] = 'update caches';
            });

        $this->model->save();

        self::assertSame(
            ['reload', 'delete', 'save', 'collect tags', 'reload', 'section event', 'update caches'],
            $steps
        );
        self::assertSame(['section/1/key'], $this->model->getData('changed_paths'));
    }

    /**
     * Any of the submitted settings may have been written before the failure.
     *
     * @param \Throwable $failure
     * @param string[] $expectedSteps
     */
    #[DataProvider('failureDataProvider')]
    public function testUpdateCachesAfterFailure(\Throwable $failure, array $expectedSteps): void
    {
        $steps = [];
        $this->prepareSave($steps, $failure);
        $this->cacheUpdater->expects($this->once())->method('update')->with(null, []);

        try {
            $this->model->save();
            self::fail('Expected the failure');
        } catch (\Throwable $caught) {
            self::assertSame($failure, $caught);
        }

        self::assertSame($expectedSteps, $steps);
        self::assertNull($this->model->getData('changed_paths'));
    }

    /**
     * @return array
     */
    public static function failureDataProvider(): array
    {
        return [
            'exception' => [new \RuntimeException('Write failed'), ['reload', 'delete', 'save', 'reload']],
            'PHP error with an open transaction' => [new \TypeError('Broken'), ['reload', 'delete', 'save']]
        ];
    }

    /**
     * Submit a new value for section/1/key and record the order of the steps.
     *
     * @param string[] $steps
     * @param \Throwable|null $failure
     * @return Value
     */
    private function prepareSave(array &$steps, ?\Throwable $failure = null): Value
    {
        $written = false;
        $this->appConfigMock->method('reinit')->willReturnCallback(static function () use (&$steps): void {
            $steps[] = 'reload';
        });
        $this->appConfigMock->method('getValue')->willReturnCallback(static function () use (&$written): string {
            return $written ? 'new' : 'old';
        });
        $deletes = $this->createStub(Transaction::class);
        $deletes->method('delete')->willReturnCallback(static function () use (&$steps, $deletes): Transaction {
            $steps[] = 'delete';
            return $deletes;
        });
        $saves = $this->createStub(Transaction::class);
        $saves->method('save')->willReturnCallback(
            static function () use (&$steps, &$written, $failure, $saves): Transaction {
                $steps[] = 'save';
                if ($failure) {
                    throw $failure;
                }
                $written = true;
                return $saves;
            }
        );
        $this->transFactoryMock->method('create')->willReturnOnConsecutiveCalls($deletes, $saves);
        $this->configLoaderMock->method('getConfigByPath')
            ->willReturn(['section/1/key' => ['value' => 'old', 'config_id' => 7]]);

        $group = $this->createStub(Group::class);
        $group->method('getPath')->willReturn('section/1');
        $field = $this->createStub(Field::class);
        $field->method('getGroupPath')->willReturn('section/1');
        $this->configStructure->method('getElement')
            ->willReturnCallback(static fn (string $path) => $path === 'section/1' ? $group : $field);
        $value = $this->createPartialMock(Value::class, []);
        $this->dataFactoryMock->method('create')->willReturn($value);

        $this->model->setSection('section');
        $this->model->setGroups(['1' => ['fields' => ['key' => ['value' => 'new']]]]);

        return $value;
    }

    /**
     * @param string $path
     * @param string $value
     * @param string $section
     * @param array $groups
     *
     * @return void
     */
    #[DataProvider('setDataByPathDataProvider')]
    public function testSetDataByPath(string $path, string $value, string $section, array $groups): void
    {
        $this->model->setDataByPath($path, $value);
        $this->assertEquals($section, $this->model->getData('section'));
        $this->assertEquals($groups, $this->model->getData('groups'));
    }

    /**
     * @return array
     */
    public static function setDataByPathDataProvider(): array
    {
        return [
            'depth 3' => [
                'a/b/c',
                'value1',
                'a',
                [
                    'b' => [
                        'fields' => [
                            'c' => ['value' => 'value1']
                        ],
                    ],
                ],
            ],
            'depth 5' => [
                'a/b/c/d/e',
                'value1',
                'a',
                [
                    'b' => [
                        'groups' => [
                            'c' => [
                                'groups' => [
                                    'd' => [
                                        'fields' => [
                                            'e' => ['value' => 'value1']
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return void
     */
    public function testSetDataByPathEmpty(): void
    {
        $this->expectException('UnexpectedValueException');
        $this->expectExceptionMessage('Path must not be empty');
        $this->model->setDataByPath('', 'value');
    }

    /**
     * @param string $path
     *
     * @return void
     */
    #[DataProvider('setDataByPathWrongDepthDataProvider')]
    public function testSetDataByPathWrongDepth(string $path): void
    {
        $currentDepth = count(explode('/', $path));
        $expectedException = 'Minimal depth of configuration is 3. Your configuration depth is ' . $currentDepth;
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage($expectedException);
        $value = 'value';
        $this->model->setDataByPath($path, $value);
    }

    /**
     * @return array
     */
    public static function setDataByPathWrongDepthDataProvider(): array
    {
        return [
            'depth 2' => ['section/group'],
            'depth 1' => ['section']
        ];
    }
}
