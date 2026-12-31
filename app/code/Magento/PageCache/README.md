# Magento_PageCache module

This module provides functionality for caching full page content in the Magento 
application. An administrator may switch between built-in caching and Varnish 
caching. Built-in caching is the default and ready to use without requiring any 
external tools.

Requests and responses are managed by the PageCache plugin. It loads data from 
cache and returns a response. If data is not present in cache, it passes the 
request to Magento and waits for the response. The response is then saved in 
cache.

Blocks can be set as private blocks by setting the property `_isScopePrivate` to 
`true`. These blocks contain personalized information and are not cached on the 
server. These blocks are rendered using an AJAX call after the page is loaded. 
Contents are cached in the browser instead.

Blocks can also be set as non-cacheable by setting the `cacheable` attribute in 
layout XML files. For example:

```xml
<block class="Block\Class" name="blockname" cacheable="false" />
```

Pages containing such blocks are not cached.

## Soft refresh

A change to the whole shop normally deletes all cached pages, and the next 
visitor of each page waits until it has been rebuilt. With soft refresh, visitors 
get the previous page immediately while a new one is built in the background. It 
is off by default. To turn it on, add this to the existing `cache` array in 
`app/etc/env.php`:

```php
'soft_refresh' => true,
```

Soft refresh needs PHP-FPM. If a requirement is missing, the Admin asks for a 
refresh as usual.

These Admin changes refresh the pages without any further action:

* Content > Widgets
* Content > Design > Configuration
* Settings that only change the look of the shop, such as the number of products 
  per page. They are listed in `etc/adminhtml/di.xml`.

Everything else works as before. This includes prices, taxes and stock, the refresh 
and flush buttons, the `cache:clean` and `cache:flush` commands and deployments. 
All of them delete the pages, even while a soft refresh is running.

* An outdated page is delivered for 5 minutes at most. After that, a visitor waits 
  for the new page.
* A slow request can fill the other cache types with the previous content after 
  they have been cleaned. They are therefore cleaned a second time 5 seconds after 
  the change, and pages built in the meantime are replaced.

An extension can add its own Admin actions to the `actions` argument of 
`Magento\PageCache\Observer\SoftRefreshAfterAdminSave`, or call 
`Magento\PageCache\Model\Cache\SoftRefresh::refresh()` after its data has been 
committed. Only do this for changes that can't affect prices, taxes, stock or access.

### Built-in cache

The PHP process that delivers an outdated page rebuilds it after the response has 
been sent. Several web servers need the same shared page cache that they already 
need for purging.

* One process rebuilds a page, and up to four processes rebuild pages at the same 
  time. To change this number, set the `maxProcesses` argument of 
  `Magento\PageCache\Model\App\BackgroundRefresh`.
* If a page can't be rebuilt, the reason is logged and the page expires after 
  5 minutes.
* In developer mode, the `X-Magento-Cache-Debug` header of an outdated page is 
  `STALE`.
* To turn soft refresh off again, remove the entry and flush the cache.

### Varnish

Varnish needs the `xkey` module, which is part of varnish-modules. The official 
Docker images for Varnish 7.7 and 8.0 include it, the image for 6.0 doesn't.

1. Turn on the setting.
2. Generate the VCL for Varnish 6 or 7 again, in the Admin or with 
   `bin/magento varnish:vcl:generate`. Use the file for Varnish 7 with Varnish 8.
3. Load the VCL. Varnish refuses it with "Could not load VMOD xkey" if the module 
   is missing, and keeps using the previous one.
4. Flush the cache once. Pages that were cached with the previous VCL can't be 
   refreshed softly.

For your own VCL, add the contents of `etc/varnish-soft-refresh.vcl` after the 
`purge` access list, and deliver outdated objects for 300 seconds at most.

* All servers in `http_cache_hosts` have to confirm the change. Otherwise the Admin 
  still asks for a refresh, and the reason is logged.
* The grace period in the generated VCL is limited to 300 seconds. A shorter one 
  is kept.
* Varnish fetches each page once, but it doesn't limit how many different pages it 
  fetches at the same time.
* If the web server answers with an error, Varnish keeps the outdated page. If the 
  web server is down, Varnish delivers it for longer than 5 minutes, as it does for 
  other expired pages.
* The Admin process stays busy for 5 seconds after the response to send the second 
  purge.
* To turn soft refresh off again, remove the entry, generate and load the VCL and 
  flush the cache.
