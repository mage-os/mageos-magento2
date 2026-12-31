<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Sales\Controller\Adminhtml\Order\Create;

use Magento\Backend\Model\Session;
use Magento\Backend\Model\Session\Quote;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\Request\Http;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * @see \Magento\Sales\Controller\Adminhtml\Order\Create\AddConfigured
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
    DataFixture(ProductFixture::class, as: 'product'),
]
class AddConfiguredTest extends AbstractBackendController
{
    /**
     * A form must not add products to the order of a form that was opened later in another tab
     *
     * @return void
     */
    public function testRequestOfReplacedFormChangesNothing(): void
    {
        $session = $this->_objectManager->get(Quote::class);
        $session->setStoreId(1);
        $session->getFormToken();

        $result = $this->dispatchAddProduct(str_repeat('0', 32));

        $this->assertTrue($result->getError());
        $this->assertStringContainsString(
            'another order form was opened in a different tab',
            (string)$result->getMessage()
        );
        $this->assertCount(0, $session->getQuote()->getAllItems());
    }

    /**
     * The form that was opened last can add products
     *
     * @return void
     */
    public function testRequestOfCurrentFormAddsProduct(): void
    {
        $session = $this->_objectManager->get(Quote::class);
        $session->setStoreId(1);

        $result = $this->dispatchAddProduct($session->getFormToken());

        $this->assertTrue($result->getOk(), (string)$result->getMessage());
        $this->assertCount(1, $session->getQuote()->getAllItems());
    }

    /**
     * Send the request of the product configuration window and return the result for its script
     *
     * @param string $formToken
     * @return \Magento\Framework\DataObject
     */
    private function dispatchAddProduct(string $formToken): \Magento\Framework\DataObject
    {
        $productId = DataFixtureStorageManager::getStorage()->get('product')->getId();
        $this->getRequest()->setMethod(Http::METHOD_POST)
            ->setPostValue(['add_product' => $productId, 'qty' => 1])
            ->setParam('as_js_varname', 'iFrameResponse');
        $this->dispatch('backend/sales/order_create/addConfigured/order_form_token/' . $formToken);

        return $this->_objectManager->get(Session::class)->getCompositeProductResult();
    }
}
