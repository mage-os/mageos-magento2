<?php
/**
 * Copyright 2022 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Translation\Test\Unit\Model\Js;

use Magento\Framework\App\Area;
use Magento\Framework\App\AreaList;
use Magento\Framework\TranslateInterface;
use Magento\Framework\View\Asset\File;
use Magento\Framework\View\Asset\File\FallbackContext;
use Magento\Framework\View\Asset\PreProcessor\Chain;
use Magento\Translation\Model\Js\Config;
use Magento\Translation\Model\Js\PreProcessor;
use Symfony\Component\Console\Input\ArgvInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PreProcessorTest extends TestCase
{
    /**
     * @var PreProcessor
     */
    private PreProcessor $model;

    /**
     * @var Config|MockObject
     */
    private $configMock;

    /**
     * @var AreaList|MockObject
     */
    private $areaListMock;

    /**
     * @var TranslateInterface|MockObject
     */
    private $translateMock;

    /**
     * @var ArgvInput|MockObject
     */
    private $inputMock;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->configMock = $this->createMock(Config::class);
        $this->areaListMock = $this->createMock(AreaList::class);
        $this->translateMock = $this->createMock(TranslateInterface::class);
        $this->inputMock = $this->createMock(ArgvInput::class);
        $this->model = new PreProcessor(
            $this->configMock,
            $this->areaListMock,
            $this->translateMock,
            $this->inputMock
        );
    }

    /**
     * @param array $options
     * @param bool $expected
     * @return void
     */
    #[DataProvider('strategyOptions')]
    public function testCompactStrategy(array $options, bool $expected): void
    {
        $model = new PreProcessor(
            $this->configMock,
            $this->areaListMock,
            $this->translateMock,
            new ArgvInput(array_merge(['bin/magento', 'setup:static-content:deploy'], $options))
        );

        self::assertSame($expected, $model->isCheckStrategyCompact());
    }

    /**
     * @return array
     */
    public static function strategyOptions(): array
    {
        return [
            'default' => [[], false],
            'long option' => [['--strategy=compact'], true],
            'short option' => [['-s', 'compact'], true],
            'standard' => [['--strategy', 'standard'], false],
        ];
    }

    /**
     * Test 'process' method.
     *
     */
    public function testProcess()
    {
        $areaCode = 'frontend';
        $themePath = '*/*';

        $chain = $this->createMock(Chain::class);
        $asset = $this->createMock(File::class);
        $context = $this->createMock(FallbackContext::class);
        $area = $this->createMock(Area::class);
        $this->configMock->expects($this->once())
            ->method('isEmbeddedStrategy')
            ->willReturn(1);
        $chain->expects($this->once())
            ->method('getAsset')
            ->willReturn($asset);
        $asset->expects($this->once())
            ->method('getContext')
            ->willReturn($context);
        $context->expects($this->atLeastOnce())
            ->method('getAreaCode')
            ->willReturn($areaCode);
        $context->expects($this->atLeastOnce())
            ->method('getLocale')
            ->willReturn('nl_NL');
        $this->translateMock->expects($this->once())
            ->method('setLocale')
            ->with('nl_NL')
            ->willReturnSelf();
        $context->expects($this->atLeastOnce())
            ->method('getThemePath')
            ->willReturn($themePath);
        $this->translateMock->expects($this->once())
            ->method('loadData')
            ->with($areaCode, false)
            ->willReturnSelf();
        $this->translateMock->expects($this->any())
            ->method('getData')
            ->willReturn(['$t("Add to Cart")' => 'In Winkelwagen']);
        $area->expects($this->once())->method('load')->willReturnSelf();
        $this->inputMock->expects($this->once())
            ->method('hasParameterOption')
            ->willReturn(true);
        $this->inputMock->expects($this->once())
            ->method('getParameterOption')
            ->willReturn('quick');
        $this->areaListMock->expects($this->once())
            ->method('getArea')
            ->with($areaCode)
            ->willReturn($area);
        $chain->expects($this->once())
            ->method('getContent')
            ->willReturn('$t("Add to Cart")');
        $this->configMock->expects($this->any())
            ->method('getPatterns')
            ->willReturn(new \ArrayIterator(
                [
                    '~(?s)\$t\(\s*([\'"])(\?\<translate\>.+?)(?<!\\\)\1\s*(*SKIP)\)(?s)~',
                    '~\$\.mage\.__\(([\'"])(.+?)\1\)~'
                ],
            ));
        $chain->expects($this->once())
            ->method('setContent')
            ->willReturn('In Winkelwagen');
        $this->model->process($chain);
    }
}
