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
get the previous page immediately and the same PHP process rebuilds it after the 
response has been sent. It is off by default. To turn it on, add this to the 
existing `cache` array in `app/etc/env.php`:

```php
'soft_refresh' => true,
```

To turn it off again, remove the entry and flush the cache.

Soft refresh needs built-in caching and PHP-FPM. Several web servers need the same 
shared page cache that they already need for purging. If a requirement is missing, 
nothing changes and the Admin asks for a refresh as usual.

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
* Rebuilding starts 5 seconds after the last change. The other cache types are 
  cleaned a second time by then, because a slow request can fill them with the 
  previous content.
* One process rebuilds a page, and up to four processes rebuild pages at the same 
  time. To change this number, set the `maxProcesses` argument of 
  `Magento\PageCache\Model\App\BackgroundRefresh`.
* If a page can't be rebuilt, the reason is logged and the page expires after 
  5 minutes.
* In developer mode, the `X-Magento-Cache-Debug` header of an outdated page is 
  `STALE`.

An extension can add its own Admin actions to the `actions` argument of 
`Magento\PageCache\Observer\SoftRefreshAfterAdminSave`, or call 
`Magento\PageCache\Model\Cache\SoftRefresh::refresh()` after its data has been 
committed. Only do this for changes that can't affect prices, taxes, stock or access.
