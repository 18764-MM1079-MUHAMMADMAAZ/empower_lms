<?php

$url = rtrim((string) env('MARKETPLACE_URL', ''), '/');

return [

    /*
    |--------------------------------------------------------------------------
    | Empower Marketplace sign-in
    |--------------------------------------------------------------------------
    |
    | The Marketplace is the OpenID Connect provider and the only way to sign
    | in. The issuer must equal the "iss" claim of its tokens exactly. Sign-in
    | stays off until the URL, client ID and client secret are all set.
    |
    */

    'oidc' => [
        'issuer' => rtrim((string) env('MARKETPLACE_OIDC_ISSUER', $url), '/'),
        'client_id' => env('MARKETPLACE_OIDC_CLIENT_ID'),
        'client_secret' => env('MARKETPLACE_OIDC_CLIENT_SECRET'),
        'authorize_url' => $url.'/oauth/authorize',
        'token_url' => $url.'/oauth/token',
        'jwks_url' => $url.'/oidc/jwks',
        'logout_url' => $url.'/oidc/logout',
    ],

];
