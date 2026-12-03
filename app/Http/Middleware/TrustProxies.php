<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

class TrustProxies extends Middleware
{
    protected $proxies = '*';

    protected $headers = Request::HEADER_X_FORWARDED_FOR
        | Request::HEADER_X_FORWARDED_HOST
        | Request::HEADER_X_FORWARDED_PORT
        | Request::HEADER_X_FORWARDED_PROTO
        | Request::HEADER_X_FORWARDED_PREFIX
        | Request::HEADER_FORWARDED;

    public function __construct()
    {
        // '*' (the historical default) trusts any source of X-Forwarded-*,
        // which lets a direct client spoof its IP. TRUSTED_PROXIES pins it
        // to the real proxy address(es) without a code change.
        $configured = trim((string) config('app.trusted_proxies', '*'));

        $this->proxies = $configured === '*' || $configured === ''
            ? '*'
            : array_map('trim', explode(',', $configured));
    }
}
