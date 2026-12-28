<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Reports\Test\Unit\BackwardCompatibility\Search\Controller\Adminhtml\Term;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Search\Controller\Adminhtml\Term\ExportSearchCsv;
use Magento\Search\Controller\Adminhtml\Term\ExportSearchExcel;
use Magento\Search\Controller\Adminhtml\Term\Index;
use Magento\Search\Controller\Adminhtml\Term\Report;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class ReportPermissionTest extends TestCase
{
    /**
     * @param string $controller
     * @param string $resource
     */
    #[DataProvider('actions')]
    public function testPermissionIsCheckedByTheController(string $controller, string $resource): void
    {
        $manager = new ObjectManager($this);
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->expects(self::exactly(2))->method('isAllowed')->with($resource)->willReturn(false, true);
        $context = $manager->getObject(Context::class, ['authorization' => $authorization]);
        $action = $manager->getObject($controller, ['context' => $context]);
        $method = new ReflectionMethod($action, '_isAllowed');

        self::assertFalse($method->invoke($action));
        self::assertTrue($method->invoke($action));
        self::assertSame(Action::ADMIN_RESOURCE, $controller::ADMIN_RESOURCE);
    }

    /**
     * @return array
     */
    public static function actions(): array
    {
        return [
            [ExportSearchCsv::class, Report::ADMIN_RESOURCE],
            [ExportSearchExcel::class, Report::ADMIN_RESOURCE],
            [Index::class, 'Magento_Search::search']
        ];
    }
}
