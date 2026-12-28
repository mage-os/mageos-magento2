
# Soft refresh: deliver outdated pages while Varnish fetches the new ones. This needs the xkey module.
import xkey;

sub vcl_recv {
    if (req.method == "PURGE" && req.http.X-Magento-Soft-Purge && client.ip ~ purge) {
        set req.http.X-Magento-Soft-Purge = xkey.softpurge("magento");
        return (synth(200, "Soft purged"));
    }
}

sub vcl_backend_response {
    # Keep the outdated page if the server can't build a new one
    if (bereq.is_bgfetch && beresp.status >= 500) {
        return (abandon);
    }
    if (beresp.http.X-Magento-Tags) {
        set beresp.http.xkey = "magento";
    }
}

sub vcl_deliver {
    unset resp.http.xkey;
}
