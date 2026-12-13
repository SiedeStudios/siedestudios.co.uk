<?php

/*
|--------------------------------------------------------------------------
| Trusted proxies
|--------------------------------------------------------------------------
|
| Only these addresses may tell the site who the visitor really is (the
| X-Forwarded-For header). Trusting everyone would let any visitor invent
| a new IP address for each request and walk straight past every rate
| limit. The default is Cloudflare's published ranges, which is safe
| whether or not the domain is proxied through Cloudflare. Set
| TRUSTED_PROXIES to a comma-separated list to use another proxy, or to
| "none" to trust nothing.
|
| https://www.cloudflare.com/ips/
|
*/

$cloudflare = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
    '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
    '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
    '2a06:98c0::/29', '2c0f:f248::/32',
];

$configured = env('TRUSTED_PROXIES');

return [
    'proxies' => match (true) {
        blank($configured) => $cloudflare,
        strtolower(trim((string) $configured)) === 'none' => [],
        default => array_values(array_filter(array_map('trim', explode(',', (string) $configured)))),
    },
];
