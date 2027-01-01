<?php

return [
    /*
    | The clinics' time zone, for every time staff and patients see (App\Support\ClinicClock).
    | Leave app.timezone on UTC: the sync with the clinics' laptops relies on it.
    */
    'timezone' => env('OTOCLOUD_TIMEZONE', 'Asia/Karachi'),

    /*
    | Credentials used by the database seeders and `php artisan demo:reset`.
    | Development/test values only — set real ones in production .env.
    */
    'seed' => [
        'super_admin_email' => env('SEED_SUPER_ADMIN_EMAIL', 'ops@otocloud.test'),
        'super_admin_password' => env('SEED_SUPER_ADMIN_PASSWORD', 'OtoCloud#Ops2026'),
        'password' => env('SEED_DEFAULT_PASSWORD', 'OtoCloud#2026'),
        // The two sample clinics (Bahawalpur, Lahore). Off in production: there only plans,
        // the super admin and the shared demo lab are created.
        'sample_labs' => (bool) env('SEED_SAMPLE_LABS', true),
    ],

    'demo' => [
        'lab_code' => 'DEMO',
        'admin_email' => 'demo.admin@otocloud.test',
    ],

    /*
    | PDF reports are rendered by headless Chrome through Browsershot (spatie/browsershot + puppeteer).
    | On a VPS: `npx puppeteer browsers install chrome`, or point PDF_CHROME_PATH at an installed Chrome.
    */
    'pdf' => [
        'chrome_path' => env('PDF_CHROME_PATH'),
        'node_binary' => env('PDF_NODE_BINARY'),
        'npm_binary' => env('PDF_NPM_BINARY'),
        'no_sandbox' => (bool) env('PDF_NO_SANDBOX', false),
        'timeout' => (int) env('PDF_TIMEOUT', 60),
        // Clinic laptops print through Microsoft Edge, which every Windows 10 and 11 has (no Node needed).
        'edge_path' => env('PDF_EDGE_PATH'),
    ],

    // Website: where the OtoCloud Helper for download is kept (default storage/app/helper).
    'helper_dir' => env('OTOCLOUD_HELPER_DIR'),

    /*
    | Clinic laptops that work without internet (app/Offline). The same code runs on the website
    | and on a laptop; only the laptop program's own .env sets OTOCLOUD_LAPTOP.
    */
    'offline' => [
        'laptop' => (bool) env('OTOCLOUD_LAPTOP', false),
        'version' => env('OTOCLOUD_VERSION'),
        // The address staff open on the laptop. Browsers send *.localhost to the computer itself.
        'link' => env('OTOCLOUD_LAPTOP_LINK', 'http://otocloud.localhost:8475'),
        // Website: where the laptop program and its installer are kept (default storage/app/offline).
        'package_dir' => env('OTOCLOUD_PACKAGE_DIR'),
    ],
];
