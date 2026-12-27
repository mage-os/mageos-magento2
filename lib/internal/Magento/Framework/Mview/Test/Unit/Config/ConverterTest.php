<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Mview\Test\Unit\Config;

use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\Mview\Config\Converter;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ConverterTest extends TestCase
{
    /**
     * @var Converter|MockObject
     */
    protected $_model;

    protected function setUp(): void
    {
        $this->_model = new Converter();
    }

    public function testConditionalSubscriptions(): void
    {
        $modules = $this->createStub(ModuleListInterface::class);
        $modules->method('has')->willReturnMap([['Magento_Enabled', true], ['Magento_Disabled', false]]);
        $converter = new Converter(moduleList: $modules);
        $dom = new \DOMDocument();
        $dom->loadXML(
            '<config><view id="sample" class="Vendor\Module\Action" group="indexer"><subscriptions>'
            . '<table name="required" entity_column="id"/>'
            . '<table name="enabled" entity_column="id" if_module_enabled="Magento_Enabled"/>'
            . '<table name="missing" entity_column="id" if_module_enabled="Magento_Disabled"/>'
            . '</subscriptions></view></config>'
        );
        $subscriptions = $converter->convert($dom)['sample']['subscriptions'];
        self::assertSame(['required', 'enabled'], array_keys($subscriptions));
    }

    public function testConvert()
    {
        $data = include __DIR__ . '/../_files/mview_config.php';
        $dom = new \DOMDocument();
        $dom->loadXML($data['inputXML']);

        $this->assertEquals($data['expected'], $this->_model->convert($dom));
    }
}
