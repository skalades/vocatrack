<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Daftar IP reverse proxy tepercaya (pisahkan dengan koma, atau '*' bila
    | berada di belakang Cloudflare / Load Balancer dinamis). Disimpan di
    | config agar tetap terbaca saat `php artisan config:cache` / `optimize`.
    |
    */

    'proxies' => env('TRUSTED_PROXIES', '127.0.0.1,::1'),

];
