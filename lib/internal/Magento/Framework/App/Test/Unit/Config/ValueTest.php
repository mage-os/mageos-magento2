<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\App\Test\Unit\Config;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ConfigSave;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ValueTest extends TestCase
{
    /**
     * @var Value
     */
    protected $model;

    /**
     * @var ManagerInterface|MockObject
     */
    protected $eventManagerMock;

    /**
     * @var ScopeConfigInterface|MockObject
     */
    protected $configMock;

    /**
     * @var TypeListInterface|MockObject
     */
    protected $cacheTypeListMock;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->configMock = $this->createMock(ScopeConfigInterface::class);
        $this->eventManagerMock = $this->createMock(ManagerInterface::class);
        $this->cacheTypeListMock = $this->getMockBuilder(TypeListInterface::class)
            ->disableOriginalConstructor()
            ->getMock();

        $objectManager = new ObjectManager($this);
        $this->model = $objectManager->getObject(
            Value::class,
            [
                'config' => $this->configMock,
                'eventDispatcher' => $this->eventManagerMock,
                'cacheTypeList' => $this->cacheTypeListMock,
            ]
        );
    }

    /**
     * @return void
     */
    public function testGetOldValue(): void
    {
        $this->configMock->expects($this->once())
            ->method('getValue')
            ->with(null, 'default')
            ->willReturn('old_value');

        $this->assertEquals('old_value', $this->model->getOldValue());
    }

    /**     * @return void
     */
    #[DataProvider('dataIsValueChanged')]
    public function testIsValueChanged($oldValue, $value, $result): void
    {
        $this->configMock->expects($this->once())
            ->method('getValue')
            ->with(null, 'default')
            ->willReturn($oldValue);

        $this->model->setValue($value);

        $this->assertEquals($result, $this->model->isValueChanged());
    }

    /**
     * @return array
     */
    public static function dataIsValueChanged(): array
    {
        return [
            ['value', 'value', false],
            ['value', 'new_value', true]
        ];
    }

    /**
     * @return void
     */
    public function testAfterLoad(): void
    {
        $this->eventManagerMock
            ->method('dispatch')
            ->willReturnCallback(function ($arg1, $arg2) {
                if ($arg1 == 'model_load_after' &&
                    $arg2 == ['object' => $this->model]) {
                    return null;
                } elseif ($arg1 == 'config_data_load_after' &&
                    $arg2 == ['data_object' => $this->model, 'config_data' => $this->model]) {
                    return null;
                }
            });

        $this->model->afterLoad();
    }

    /**     * @return void
     */
    #[DataProvider('dataProviderGetFieldsetDataValue')]
    public function testGetFieldsetDataValue($fieldsetData, $key, $result): void
    {
        $this->model->setData('fieldset_data', $fieldsetData);
        $this->assertEquals($result, $this->model->getFieldsetDataValue($key));
    }

    /**
     * @return array
     */
    public static function dataProviderGetFieldsetDataValue(): array
    {
        return [
            [
                ['key' => 'value'],
                'key',
                'value'
            ],
            [
                ['key' => 'value'],
                'none',
                null
            ],
            [
                'value',
                'key',
                null
            ]
        ];
    }

    /**     * @return void
     */
    #[DataProvider('afterSaveDataProvider')]
    public function testAfterSave($callNumber, $oldValue): void
    {
        $this->cacheTypeListMock->expects($this->exactly($callNumber))
            ->method('invalidate');
        $this->configMock->expects($this->any())
            ->method('getValue')
            ->willReturn($oldValue);
        $this->model->setValue('some_value');
        $this->assertInstanceOf(get_class($this->model), $this->model->afterSave());
    }

    /**
     * @return array
     */
    public static function afterSaveDataProvider(): array
    {
        return [
            [0, 'some_value'],
            [1, 'other_value']
        ];
    }

    /**
     * @return void
     */
    public function testSectionSaveReloadsConfigurationAfterBothTransactions(): void
    {
        $config = $this->createMock(ReinitableConfigInterface::class);
        $config->expects($this->once())->method('reinit');
        $this->cacheTypeListMock->expects($this->never())->method('invalidate');
        ConfigSave::execute($config, function (): void {
            $this->model->setValue('new value');
            $this->model->afterSave();
            $this->model->afterDelete();
        });
    }

    /**
     * A failed nested write cannot suppress invalidations from the rest of the request.
     */
    public function testFailureRestoresThePreviousReloadState(): void
    {
        $config = $this->createMock(ReinitableConfigInterface::class);
        $config->expects($this->exactly(2))->method('reinit');
        $this->cacheTypeListMock->expects($this->once())->method('invalidate')->with('config');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Write failed');
        try {
            ConfigSave::execute($config, function () use ($config): void {
                try {
                    ConfigSave::execute($config, static function (): void {
                        throw new \RuntimeException('Write failed');
                    });
                } finally {
                    self::assertTrue(ConfigSave::isReloadPending());
                    $this->model->afterDelete();
                }
            });
        } finally {
            self::assertFalse(ConfigSave::isReloadPending());
            $this->model->afterDelete();
        }
    }

    /**
     * @return void
     */
    public function testAfterDelete(): void
    {
        $this->cacheTypeListMock->expects($this->once())->method('invalidate');
        $this->assertInstanceOf(get_class($this->model), $this->model->afterDelete());
    }

    /**
     * A PHP error leaves the transaction open. A reload would cache values that are rolled back afterwards.
     */
    public function testErrorDoesNotReloadUncommittedValues(): void
    {
        $config = $this->createMock(ReinitableConfigInterface::class);
        $config->expects(self::never())->method('reinit');
        $this->expectException(\TypeError::class);
        try {
            ConfigSave::execute($config, static function (): void {
                throw new \TypeError('Broken backend model');
            });
        } finally {
            self::assertFalse(ConfigSave::isReloadPending());
        }
    }
}
