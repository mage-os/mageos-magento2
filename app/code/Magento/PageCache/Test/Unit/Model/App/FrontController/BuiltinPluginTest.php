<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\PageCache\Test\Unit\Model\App\FrontController;

use Closure;
use Laminas\Http\Header\GenericHeader;
use Magento\Framework\App\FrontControllerInterface;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\PageCache\NotCacheableInterface;
use Magento\Framework\App\PageCache\Version;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\Http;
use Magento\Framework\App\State;
use Magento\Framework\Controller\ResultInterface;
use Magento\PageCache\Model\App\BackgroundRefresh;
use Magento\PageCache\Model\App\FrontController\BuiltinPlugin;
use Magento\PageCache\Model\Config;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BuiltinPluginTest extends TestCase
{
    /**
     * @var BuiltinPlugin
     */
    protected $plugin;

    /**
     * @var Config|MockObject
     */
    protected $configMock;

    /**
     * @var Version|MockObject
     */
    protected $versionMock;

    /**
     * @var Kernel|MockObject
     */
    protected $kernelMock;

    /**
     * @var State|MockObject
     */
    protected $stateMock;

    /**
     * @var Http|MockObject
     */
    protected $responseMock;

    /**
     * @var FrontControllerInterface|MockObject
     */
    protected $frontControllerMock;

    /**
     * @var Closure
     */
    protected $closure;

    /**
     * @var RequestInterface|MockObject
     */
    protected $requestMock;

    /**
     * @var BackgroundRefresh|MockObject
     */
    private $backgroundRefreshMock;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->configMock = $this->createMock(Config::class);
        $this->versionMock = $this->createMock(Version::class);
        $this->kernelMock = $this->createMock(Kernel::class);
        $this->stateMock = $this->createMock(State::class);
        $this->frontControllerMock = $this->createMock(FrontControllerInterface::class);
        $this->requestMock = $this->createMock(RequestInterface::class);
        $this->responseMock = $this->createMock(Http::class);
        $response = $this->responseMock;
        $this->closure = function () use ($response) {
            return $response;
        };
        $this->backgroundRefreshMock = $this->createMock(BackgroundRefresh::class);
        $this->plugin = new BuiltinPlugin(
            $this->configMock,
            $this->versionMock,
            $this->kernelMock,
            $this->stateMock,
            $this->backgroundRefreshMock
        );
    }

    /**
     * An outdated page is delivered first and rendered by a second dispatch that ignores the cached page
     *
     * @return void
     */
    public function testOutdatedPageIsDeliveredAndRebuiltLater(): void
    {
        $this->configMock->method('getType')->willReturn(Config::BUILT_IN);
        $this->configMock->method('isEnabled')->willReturn(true);
        $this->stateMock->method('getMode')->willReturn(State::MODE_DEVELOPER);
        $outdated = $this->createMock(Http::class);
        $outdated->expects($this->once())->method('setHeader')->with('X-Magento-Cache-Debug', 'STALE', true);
        $this->kernelMock->expects($this->once())->method('load')->willReturn($outdated);
        $this->kernelMock->method('getOutdatedIdentifier')->willReturn('page');
        $this->kernelMock->expects($this->once())->method('process')->with($this->responseMock);
        $render = null;
        $this->backgroundRefreshMock->expects($this->once())->method('schedule')->willReturnCallback(
            function (\Closure $closure) use (&$render): void {
                $render = $closure;
            }
        );
        $this->frontControllerMock->expects($this->once())->method('dispatch')->with($this->requestMock)
            ->willReturnCallback(
                fn () => $this->plugin->aroundDispatch($this->frontControllerMock, $this->closure, $this->requestMock)
            );

        $this->assertSame(
            $outdated,
            $this->plugin->aroundDispatch(
                $this->frontControllerMock,
                fn () => $this->fail('The visitor must not wait.'),
                $this->requestMock
            )
        );
        $this->assertSame($this->responseMock, $render());
    }

    /**
     * @return void
     */
    #[DataProvider('dataProvider')]
    public function testAroundDispatchProcessIfCacheMissed($state): void
    {
        $header = GenericHeader::fromString('Cache-Control: no-cache');
        $this->configMock
            ->expects($this->once())
            ->method('getType')
            ->willReturn(Config::BUILT_IN);
        $this->configMock->expects($this->once())
            ->method('isEnabled')
            ->willReturn(true);
        $this->versionMock
            ->expects($this->once())
            ->method('process');
        $this->kernelMock
            ->expects($this->once())
            ->method('load')
            ->willReturn(false);
        $this->stateMock->expects($this->any())
            ->method('getMode')
            ->willReturn($state);
        if ($state == State::MODE_DEVELOPER) {
            $this->responseMock
                ->method('setHeader')
                ->willReturnCallback(
                    function ($arg1, $arg2 = null, $arg3 = null) {
                        if ($arg1 === 'X-Magento-Cache-Control') {
                            return null;
                        } elseif ($arg1 === 'X-Magento-Cache-Debug' && $arg2 === 'MISS' && $arg3 === true) {
                            return null;
                        }
                    }
                );
        } else {
            $this->responseMock->expects($this->never())
                ->method('setHeader');
        }
        $this->responseMock
            ->expects($this->once())
            ->method('getHeader')
            ->with('Cache-Control')
            ->willReturn($header);
        $this->kernelMock
            ->expects($this->once())
            ->method('process')
            ->with($this->responseMock);
        $this->assertSame(
            $this->responseMock,
            $this->plugin->aroundDispatch($this->frontControllerMock, $this->closure, $this->requestMock)
        );
    }

    /**
     * @return void
     */
    #[DataProvider('dataProvider')]
    public function testAroundDispatchReturnsResultInterfaceProcessIfCacheMissed($state): void
    {
        $this->configMock
            ->expects($this->once())
            ->method('getType')
            ->willReturn(Config::BUILT_IN);
        $this->configMock->expects($this->once())
            ->method('isEnabled')
            ->willReturn(true);
        $this->versionMock
            ->expects($this->once())
            ->method('process');
        $this->kernelMock
            ->expects($this->once())
            ->method('load')
            ->willReturn(false);
        $this->stateMock->expects($this->any())
            ->method('getMode')
            ->willReturn($state);

        $result = $this->createMock(ResultInterface::class);
        $result->expects($this->never())->method('setHeader');
        $closure =  function () use ($result) {
            return $result;
        };

        $this->assertSame(
            $result,
            $this->plugin->aroundDispatch($this->frontControllerMock, $closure, $this->requestMock)
        );
    }

    /**
     * @return void
     */
    #[DataProvider('dataProvider')]
    public function testAroundDispatchReturnsCache($state): void
    {
        $this->configMock
            ->expects($this->once())
            ->method('getType')
            ->willReturn(Config::BUILT_IN);
        $this->configMock->expects($this->once())
            ->method('isEnabled')
            ->willReturn(true);
        $this->versionMock
            ->expects($this->once())
            ->method('process');
        $this->kernelMock
            ->expects($this->once())
            ->method('load')
            ->willReturn($this->responseMock);
        $this->backgroundRefreshMock->expects($this->never())->method('schedule');

        $this->stateMock->expects($this->any())
            ->method('getMode')
            ->willReturn($state);
        if ($state == State::MODE_DEVELOPER) {
            $this->responseMock->expects($this->once())
                ->method('setHeader')
                ->with('X-Magento-Cache-Debug');
        } else {
            $this->responseMock->expects($this->never())
                ->method('setHeader');
        }
        $this->assertSame(
            $this->responseMock,
            $this->plugin->aroundDispatch($this->frontControllerMock, $this->closure, $this->requestMock)
        );
    }

    /**
     * @return void
     */
    #[DataProvider('dataProvider')]
    public function testAroundDispatchDisabled($state): void
    {
        $this->configMock
            ->expects($this->any())
            ->method('getType')
            ->willReturn(null);
        $this->configMock->expects($this->any())
            ->method('isEnabled')
            ->willReturn(true);
        $this->versionMock
            ->expects($this->once())
            ->method('process');
        $this->stateMock->expects($this->any())
            ->method('getMode')
            ->willReturn($state);
        $this->responseMock->expects($this->never())
            ->method('setHeader');
        $this->assertSame(
            $this->responseMock,
            $this->plugin->aroundDispatch($this->frontControllerMock, $this->closure, $this->requestMock)
        );
    }

    /**
     * @return void
     */
    public function testAroundNotCacheableResponse(): void
    {
        $this->configMock
            ->expects($this->once())
            ->method('getType')
            ->willReturn(Config::BUILT_IN);
        $this->configMock->expects($this->once())
            ->method('isEnabled')
            ->willReturn(true);
        $this->versionMock
            ->expects($this->once())
            ->method('process');
        $this->kernelMock->expects($this->once())
            ->method('load')
            ->willReturn(false);
        $this->stateMock->expects($this->never())
            ->method('getMode');
        $this->kernelMock->expects($this->never())
            ->method('process');
        $this->responseMock->expects($this->never())
            ->method('setHeader');
        $notCacheableResponse = $this->createMock(NotCacheableInterface::class);
        $this->assertSame(
            $notCacheableResponse,
            $this->plugin->aroundDispatch(
                $this->frontControllerMock,
                fn () => $notCacheableResponse,
                $this->requestMock
            )
        );
    }

    /**
     * @return array
     */
    public static function dataProvider(): array
    {
        return [
            'developer_mode' => [State::MODE_DEVELOPER],
            'production' => [State::MODE_PRODUCTION]
        ];
    }
}
