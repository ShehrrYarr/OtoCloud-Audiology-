<?php

return [
    /*
    | Credentials used by the database seeders and `php artisan demo:reset`.
    | Development/test values only — set real ones in production .env.
    */
    'seed' => [
        'super_admin_email' => env('SEED_SUPER_ADMIN_EMAIL', 'ops@otocloud.test'),
        'super_admin_password' => env('SEED_SUPER_ADMIN_PASSWORD', 'OtoCloud#Ops2026'),
        'password' => env('SEED_DEFAULT_PASSWORD', 'OtoCloud#2026'),
    ],

    'demo' => [
        'lab_code' => 'DEMO',
        'admin_email' => 'demo.admin@otocloud.test',
    ],
];
