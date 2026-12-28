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

    /*
    |--------------------------------------------------------------------------
    | Empower Marketplace API
    |--------------------------------------------------------------------------
    |
    | The LMS reads practices and their purchases with its own credentials,
    | which are not the ones used for sign-in. The Marketplace does not offer
    | this API yet; the client follows the proposed contract.
    |
    */

    'api' => [
        'url' => $url === '' ? null : $url.'/api/lms/v1',
        'token_url' => $url.'/oauth/token',
        'client_id' => env('MARKETPLACE_API_CLIENT_ID'),
        'client_secret' => env('MARKETPLACE_API_CLIENT_SECRET'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Empower Marketplace events
    |--------------------------------------------------------------------------
    |
    | The Marketplace signs the changes it reports to /api/marketplace/webhooks.
    | To replace the secret, move the old one to "previous" until the
    | Marketplace uses the new one. Without a secret every event is refused.
    |
    */

    'webhooks' => [
        'secret' => env('MARKETPLACE_WEBHOOK_SECRET'),
        'previous_secret' => env('MARKETPLACE_WEBHOOK_PREVIOUS_SECRET'),
    ],

];
