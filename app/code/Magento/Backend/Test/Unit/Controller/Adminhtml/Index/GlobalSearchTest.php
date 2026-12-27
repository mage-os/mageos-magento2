<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Backend\Test\Unit\Controller\Adminhtml\Index;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Controller\Adminhtml\Index\GlobalSearch;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\DataObject;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;

class GlobalSearchTest extends TestCase
{
    /**
     * The order of the results must not depend on the order in which the modules are loaded
     */
    public function testExecuteSortsSearchModules(): void
    {
        $context = $this->createStub(Context::class);
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnArgument(1);
        $context->method('getRequest')->willReturn($request);
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);
        $context->method('getAuthorization')->willReturn($authorization);
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('create')->willReturnCallback(
            static fn (string $name): DataObject => new class (['results' => [['name' => $name]]]) extends DataObject {
                /**
                 * Search modules load their results into the "results" field
                 *
                 * @return $this
                 */
                public function load(): self
                {
                    return $this;
                }
            }
        );
        $context->method('getObjectManager')->willReturn($objectManager);

        $result = $this->createMock(Json::class);
        $result->expects($this->once())->method('setData')
            ->with([['name' => 'customers'], ['name' => 'orders'], ['name' => 'config'], ['name' => 'extension']])
            ->willReturnSelf();
        $resultFactory = $this->createStub(JsonFactory::class);
        $resultFactory->method('create')->willReturn($result);

        $controller = new GlobalSearch($context, $resultFactory, [
            'config' => ['class' => 'config', 'acl' => 'Magento_Config::config', 'sortOrder' => 30],
            'extension' => ['class' => 'extension', 'acl' => false],
            'customers' => ['class' => 'customers', 'acl' => 'Magento_Customer::customer', 'sortOrder' => 10],
            'orders' => ['class' => 'orders', 'acl' => 'Magento_Sales::sales', 'sortOrder' => 20],
        ]);

        $controller->execute();
    }
}
