<?php
/**
 * Copyright 2013 Adobe
 * All Rights Reserved.
 */
namespace Magento\Checkout\Block\Cart;

use Magento\Captcha\Block\Captcha;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\Route\OptionalRoutes;

/**
 * Block with apply-coupon form.
 *
 * @api
 * @since 100.0.2
 */
class Coupon extends \Magento\Checkout\Block\Cart\AbstractCart
{
    /**
     * @var string
     */
    private string $couponPostRoute;

    /**
     * @param \Magento\Framework\View\Element\Template\Context $context
     * @param \Magento\Customer\Model\Session $customerSession
     * @param \Magento\Checkout\Model\Session $checkoutSession
     * @param array $data
     * @param OptionalRoutes|null $optionalRoutes
     * @codeCoverageIgnore
     */
    public function __construct(
        \Magento\Framework\View\Element\Template\Context $context,
        \Magento\Customer\Model\Session $customerSession,
        \Magento\Checkout\Model\Session $checkoutSession,
        array $data = [],
        ?OptionalRoutes $optionalRoutes = null
    ) {
        $optionalRoutes ??= ObjectManager::getInstance()->get(OptionalRoutes::class);
        $this->couponPostRoute = $optionalRoutes->get('checkout_coupon_post');
        parent::__construct($context, $customerSession, $checkoutSession, $data);
        $this->_isScopePrivate = true;
    }

    /**
     * The coupon action is only registered with cart price rules.
     *
     * @return string
     */
    protected function _toHtml()
    {
        return $this->couponPostRoute !== '' ? parent::_toHtml() : '';
    }

    /**
     * Return the form action only when the coupon handler is available.
     *
     * @return string
     */
    public function getCouponPostUrl(): string
    {
        return $this->couponPostRoute !== '' ? $this->getUrl($this->couponPostRoute) : '';
    }

    /**
     * Applied code.
     *
     * @return string
     * @codeCoverageIgnore
     */
    public function getCouponCode()
    {
        return $this->getQuote()->getCouponCode();
    }

    /**
     * @inheritDoc
     * @since 100.3.2
     */
    protected function _prepareLayout()
    {
        if ($this->couponPostRoute !== '' && !$this->getChildBlock('captcha')) {
            $this->addChild(
                'captcha',
                Captcha::class,
                [
                    'cacheable' => false,
                    'after' => '-',
                    'form_id' => 'sales_rule_coupon_request',
                    'image_width' => 230,
                    'image_height' => 230
                ]
            );
        }

        return parent::_prepareLayout();
    }
}
