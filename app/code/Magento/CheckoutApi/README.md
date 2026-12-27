# Magento_CheckoutApi

This module provides shared cart, payment and checkout configuration contracts.
It keeps the existing PHP names so that extensions can type-hint those contracts
without pulling in the storefront checkout.

## Choosing a dependency

Require the module that provides the feature your extension uses.

- Use `Magento_CheckoutApi` for shared contracts such as `Magento\Checkout\Model\ConfigProviderInterface`.
- Use `Magento_Quote` to load or save carts.
- Use `Magento_Sales` to place orders or read order taxes.
- Use `Magento_Checkout` for the storefront checkout flow.

When the relevant provider is absent, cart access and order placement report
that the operation is unavailable. An empty cart count alone does not establish
that customers can place orders.
