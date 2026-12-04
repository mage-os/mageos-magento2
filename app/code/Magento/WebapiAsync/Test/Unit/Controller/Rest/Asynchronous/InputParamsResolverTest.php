<?php
/**
 * Copyright 2025 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\WebapiAsync\Test\Unit\Controller\Rest\Asynchronous;

use Magento\Framework\Reflection\MethodsMap;
use Magento\Framework\Webapi\Rest\Request;
use Magento\Framework\Webapi\ServiceInputProcessor;
use Magento\Framework\Webapi\Validator\EntityArrayValidator\InputArraySizeLimitValue;
use Magento\Webapi\Controller\Rest\InputParamsResolver as WebapiInputParamsResolver;
use Magento\Webapi\Controller\Rest\ParamsOverrider;
use Magento\Webapi\Controller\Rest\RequestValidator;
use Magento\Webapi\Controller\Rest\Router;
use Magento\Webapi\Controller\Rest\Router\Route;
use Magento\WebapiAsync\Controller\Rest\Asynchronous\InputParamsResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class InputParamsResolverTest extends TestCase
{
    /**
     * @var Request|MockObject
     */
    private $requestMock;

    /**
     * @var ParamsOverrider|MockObject
     */
    private $paramsOverriderMock;

    /**
     * @var ServiceInputProcessor|MockObject
     */
    private $serviceInputProcessorMock;

    /**
     * @var Router|MockObject
     */
    private $routerMock;

    /**
     * @var RequestValidator|MockObject
     */
    private $requestValidatorMock;

    /**
     * @var WebapiInputParamsResolver|MockObject
     */
    private $webapiInputParamsResolverMock;

    /**
     * @var InputArraySizeLimitValue|MockObject
     */
    private $inputArraySizeLimitValueMock;

    /**
     * @var MethodsMap|MockObject
     */
    private $methodsMap;

    protected function setUp(): void
    {
        $this->requestMock = $this->createMock(Request::class);
        $this->paramsOverriderMock = $this->createMock(ParamsOverrider::class);
        $this->serviceInputProcessorMock = $this->createMock(ServiceInputProcessor::class);
        $this->routerMock = $this->createMock(Router::class);
        $this->requestValidatorMock = $this->createMock(RequestValidator::class);
        $this->webapiInputParamsResolverMock = $this->createMock(WebapiInputParamsResolver::class);
        $this->inputArraySizeLimitValueMock = $this->createMock(InputArraySizeLimitValue::class);
        $this->methodsMap = $this->createMock(MethodsMap::class);
    }

    #[DataProvider('requestBodyDataProvider')]
    public function testResolveAsyncBulkShouldThrowAnErrorForInvalidRequestData(
        array $requestData,
        string $expectedExceptionMessage
    ): void {
        $routeMock = $this->createMock(Route::class);
        $routeMock->method('getParameters')
            ->willReturn([]);
        $this->webapiInputParamsResolverMock->method('getRoute')
            ->willReturn($routeMock);
        $this->paramsOverriderMock->method('override')
            ->willReturnArgument(0);
        $this->requestMock->expects($this->once())
            ->method('getBodyParams')
            ->willReturn($requestData);
        $this->expectException(\Magento\Framework\Webapi\Exception::class);
        $this->expectExceptionMessage($expectedExceptionMessage);
        $this->getModel(true)->resolve();
    }

    public function testResolveAsyncBulk(): void
    {
        $requestData = [['param1' => 'value1'], ['param1' => 'value1']];
        $routeMock = $this->createMock(Route::class);
        $routeMock->method('getServiceClass')
            ->willReturn('serviceClass');
        $routeMock->method('getServiceMethod')
            ->willReturn('serviceMethod');
        $routeMock->method('getParameters')
            ->willReturn([]);
        $this->paramsOverriderMock->method('override')
            ->willReturnArgument(0);
        $this->webapiInputParamsResolverMock->method('getRoute')
            ->willReturn($routeMock);
        $this->requestMock->expects($this->once())
            ->method('getBodyParams')
            ->willReturn($requestData);
        $this->serviceInputProcessorMock->expects($this->exactly(2))
            ->method('process')
            ->willReturnArgument(2);
        $this->assertEquals($requestData, $this->getModel(true)->resolve());
    }

    /**
     * Route and query parameters must not be treated as bulk items
     *
     * A query string, or a plugin that matches the regular REST router on the request before the bulk
     * input is read (here "sku" = "bySku" for /async/bulk/V1/products/bySku), adds request parameters.
     * They must not make the request body look like a non-list.
     */
    #[DataProvider('bulkHttpMethodDataProvider')]
    public function testResolveAsyncBulkIgnoresRouteParameters(string $httpMethod): void
    {
        $requestBody = [['product' => ['sku' => 'product_1']], ['product' => ['sku' => 'product_2']]];
        $routeParams = ['sku' => 'bySku'];
        $routeMock = $this->createMock(Route::class);
        $routeMock->method('getServiceClass')
            ->willReturn('serviceClass');
        $routeMock->method('getServiceMethod')
            ->willReturn('serviceMethod');
        $routeMock->method('getParameters')
            ->willReturn([]);
        $this->paramsOverriderMock->method('override')
            ->willReturnArgument(0);
        $this->webapiInputParamsResolverMock->method('getRoute')
            ->willReturn($routeMock);
        $this->requestMock->method('getHttpMethod')
            ->willReturn($httpMethod);
        $this->requestMock->method('getParams')
            ->willReturn($routeParams);
        $this->requestMock->method('getBodyParams')
            ->willReturn($requestBody);
        $this->requestMock->method('getRequestData')
            ->willReturn(
                $httpMethod === Request::HTTP_METHOD_DELETE
                    ? $routeParams
                    : array_merge($requestBody, $routeParams)
            );
        $this->serviceInputProcessorMock->expects($this->exactly(2))
            ->method('process')
            ->willReturnArgument(2);

        $model = $this->getModel(true);
        $this->assertSame($requestBody, $model->resolve());
        $this->assertSame($requestBody, $model->getInputData());
    }

    public static function bulkHttpMethodDataProvider(): array
    {
        return [
            'POST' => [Request::HTTP_METHOD_POST],
            'PUT' => [Request::HTTP_METHOD_PUT],
            'DELETE' => [Request::HTTP_METHOD_DELETE],
        ];
    }

    /**
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    #[DataProvider('requestBodyDataProvider')]
    public function testResolveAsync(
        array $requestData,
        string $expectedExceptionMessage
    ): void {
        $this->webapiInputParamsResolverMock->expects($this->once())
            ->method('resolve')
            ->willReturn($requestData);
        $this->requestMock->method('getRequestData')
            ->willReturn($requestData);
        $this->assertEquals([$requestData], $this->getModel(false)->resolve());
    }

    public static function requestBodyDataProvider(): array
    {
        return [
            [[1 => []], 'Request body must be an array'],
            [['0str' => []], 'Request body must be an array'],
            [['str' => []], 'Request body must be an array'],
            [['str' => [], 1 => []], 'Request body must be an array'],
            [['str' => [], 0 => [], 1 => []], 'Request body must be an array'],
        ];
    }

    private function getModel(bool $isBulk = false): InputParamsResolver
    {
        return new InputParamsResolver(
            $this->requestMock,
            $this->paramsOverriderMock,
            $this->serviceInputProcessorMock,
            $this->routerMock,
            $this->requestValidatorMock,
            $this->webapiInputParamsResolverMock,
            $isBulk,
            $this->inputArraySizeLimitValueMock,
            $this->methodsMap
        );
    }
}
