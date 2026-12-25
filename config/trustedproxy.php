<?php

return [

    /*
    | Addresses of the load balancers or reverse proxies in front of LearnForge, separated by commas (IP or CIDR); `*`
    | trusts whichever address calls PHP and is only safe when nothing but the proxy can reach it. Empty trusts nobody.
    | Read by Illuminate\Http\Middleware\TrustProxies. Behind a proxy this must be set: without it every visitor has the
    | proxy's address, so the sign-in limits count all of them as one, and https is not seen (LF-Tech-Runtime-Requirements).
    */
    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
