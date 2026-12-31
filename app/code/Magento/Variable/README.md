# Magento_Variable module

This module allows to create custom variables and then use them in email templates or in WYSIWYG editor for editing description of system entities.

## Configuration directives in cached CMS content

To opt in, set `'cms_config_tags' => true` in the existing `cache` array in `app/etc/env.php` on all nodes.
The feature is off by default. When enabling, disabling or rolling back, refresh existing block HTML, full
pages, GraphQL resolver results and external page caches once after deploying all readers.

When rendering a CMS page, block, static block widget or CMS GraphQL response, the template filter records
the allowed `{{config path="..."}}` directives it actually reads. Empty values are tracked too.
Each tag identifies a store view and a digest of the path. Tags contain no setting values.

Saving a configuration section compares the effective settings in that section across the affected store
views. A store override that still has the same value keeps its cached entries. After commit, the changed
identities reach the block cache and the existing `clean_cache_by_tags` observers for pages, proxies and GraphQL.
If block HTML uses a dedicated frontend, both that frontend and the default cache receive the tags.
The same applies to custom variables. A failed local clean or a thrown observer exception flags the
registered block, page and GraphQL resolver caches for manual recovery. Check external purge delivery separately.

This covers section saves through `Magento\Config\Model\Config::save()`. A custom filter, a field mapped
to another section, a direct storage write or an extension that reads configuration independently needs
its own cache dependencies. Existing cache warnings remain available for those consumers.
