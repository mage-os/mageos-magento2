# Magento_Directory module

This module enables the management of countries and regions recognized by the store and associated data
like the country code and currency rates.
It also enables conversion of prices to a specified currency format.

## Region codes

When the country is supplied separately, use the ISO 3166-2 suffix as a string.
For example, Germany (`DE`) and Bavaria (`BY`) identify the same region as `DE` and
`DE-BY` or the historical code `BAY`. Keep leading zeros such as `01` for Ain in France.

`Region::loadByCode()`, table rate imports and tax rate imports accept all three forms.
For collection lookups, apply `addCountryFilter('DE')` before filtering by a single code.
An exact stored code takes precedence. When searching by code or name, an exact
default name also takes precedence over an alias. If a merchant code such as
`by` conflicts with the `BY` suffix for `BAY`, the country endpoints omit that
suffix. Use the original stored codes (`by` and `BAY`) in CSV files.

The Directory country endpoints keep the stored `code` and expose the suffix in
`available_regions[].extension_attributes.iso_code` where a unique mapping exists.
Postal destinations such as US military addresses keep their existing codes.
Region IDs, names, stored codes and exports remain unchanged.
