<?php

return [

    // Saklar utama pencatatan aktivitas. Matikan saat import data besar atau investigasi insiden.
    'enabled' => env('ACTIVITY_LOG_ENABLED', true),

    // Retensi log (hari). Dipakai oleh `php artisan activity:prune`.
    'keep_days' => env('ACTIVITY_LOG_KEEP_DAYS', 30),

    // Method yang tidak perlu dicatat.
    'ignore_methods' => ['HEAD', 'OPTIONS'],

    // Path yang tidak dicatat: panel admin, aset, health check, dan endpoint Livewire.
    'ignore_paths' => [
        'up',
        'admin',
        'admin/*',
        'livewire/*',
        'build/*',
        'storage/*',
        'favicon.ico',
    ],
];
