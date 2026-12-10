<?php

return [
    'currency' => [
        'code' => env('APP_CURRENCY_CODE', 'NIO'),
        'symbol' => env('APP_CURRENCY_SYMBOL', 'C$'),
        'locale' => env('APP_CURRENCY_LOCALE', 'es-NI'),
        'decimals' => (int) env('APP_CURRENCY_DECIMALS', 2),
    ],

    'appearance' => [
        'theme' => env('TECHNIPOS_DEFAULT_THEME', 'system'),
        'density' => env('TECHNIPOS_DEFAULT_DENSITY', 'comfortable'),
    ],

    'defaults' => [
        'business_name' => env('APP_NAME', 'TechNiPos'),
        'branch_name' => env('TECHNIPOS_DEFAULT_BRANCH_NAME', 'Sucursal Principal'),
        'branch_code' => env('TECHNIPOS_DEFAULT_BRANCH_CODE', 'MAIN'),
    ],
];
