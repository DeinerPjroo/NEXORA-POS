<?php

return [
    'network' => env('NEXORA_LOCAL_NETWORK') === '6-B2',
    'installation' => env('NEXORA_LOCAL_INSTALLATION'),
    'tenant' => (int) env('NEXORA_LOCAL_TENANT', 0),
    'branch' => (int) env('NEXORA_LOCAL_BRANCH', 0),
    'proxy_secret' => env('NEXORA_LOCAL_PROXY_SECRET', ''),
    'public_url' => env('FRONTEND_URL'),
    'ca_fingerprint' => env('NEXORA_LOCAL_CA_FINGERPRINT'),
];
