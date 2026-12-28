# Magento_TaxClass

This module owns the `tax_class` table and the PHP contracts and models used to
look up product and customer tax classes. Catalog and customer data can refer to
these classes independently of the tax calculation engine.

`Magento_Tax` supplies tax rates, calculations and the checks that prevent deletion
of classes still assigned to products or customers. Without those checks, class
deletion is unavailable.

## Upgrading

Keep `Magento_TaxClass` enabled when upgrading an existing store. The table name,
class IDs and `Magento\Tax` PHP names stay the same. The setup patch seeds the
default classes on a new installation and preserves existing custom classes.
