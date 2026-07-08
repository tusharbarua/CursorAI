<?php

return [
    'name' => env('APP_NAME', 'Alektra Renewable ERP'),
    'env' => env('APP_ENV', 'production'),
    'debug' => (bool) env('APP_DEBUG', false),
    'url' => env('APP_URL', 'https://erp.alektraepc.com'),
    'timezone' => env('APP_TIMEZONE', 'UTC'),
    'locale' => env('APP_LOCALE', 'en'),
    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),
    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),
    'cipher' => 'AES-256-CBC',
    'key' => env('APP_KEY'),
    'previous_keys' => [
        ...array_filter(
            explode(',', env('APP_PREVIOUS_KEYS', ''))
        ),
    ],
    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],
    'currency' => env('APP_CURRENCY', 'BDT'),
    'default_vat_rate' => env('APP_VAT_RATE', 15),
    'default_organization_id' => env('DEFAULT_ORGANIZATION_ID', 1),
    'frontend_url' => env('FRONTEND_URL', 'https://erp.alektraepc.com'),
    'public_website' => env('PUBLIC_WEBSITE', 'alektraepc.com'),
    'quotation_verification_url_base' => env('QUOTATION_VERIFICATION_URL_BASE', 'https://erp.alektraepc.com/verify/quotation'),
    'certificate_verification_url_base' => env('CERTIFICATE_VERIFICATION_URL_BASE', 'https://erp.alektraepc.com/certificate/verify'),
];
