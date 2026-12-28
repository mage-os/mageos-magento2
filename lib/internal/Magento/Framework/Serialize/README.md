# Serialize

**Serialize** library provides interface *SerializerInterface* and multiple implementations:

 * *Json* - default implementation. Uses PHP native json_encode/json_decode functions;
 * *JsonHexTag* - default implementation. Uses PHP native json_encode/json_decode functions with `JSON_HEX_TAG` option enabled;
 * *Serialize* - less secure than *Json*, but gives higher performance on big arrays. Uses PHP native serialize/unserialize functions, does not unserialize objects on PHP 7;
 * *Igbinary* - fastest and most compact for big arrays. Needs the optional igbinary PHP extension, check `isAvailable()` first. Can unserialize objects, so only use it for data the application wrote itself, and wrap it in *Signed* when that data lives in a shared store such as the cache;
 * *Signed* - wraps another serializer and prefixes its output with an HMAC keyed on the deployment crypt key. Data that fails the check is rejected before the wrapped serializer unserializes it.

Using *Serialize* implementation directly is discouraged, always use *SerializerInterface*, using *Serialize* implementation may lead to security vulnerabilities.
