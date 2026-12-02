<?php

return [

    // Saklar utama. Matikan saat import data besar atau investigasi insiden.
    'enabled' => env('IP_BLOCKING_ENABLED', true),

    // Alamat yang tidak pernah diblokir walau ada di tabel blocked_ips.
    // Loopback wajib ada agar akses lokal & health check tidak ikut terkunci.
    'whitelist' => array_values(array_filter(array_map('trim', explode(',', (string) env(
        'IP_BLOCKING_WHITELIST',
        '127.0.0.1,::1',
    ))))),

    // Deteksi kandidat dari activity_logs (saran saja, bukan auto-block).
    'candidate_window_hours' => env('IP_BLOCKING_CANDIDATE_HOURS', 24),
    'candidate_min_failures' => env('IP_BLOCKING_CANDIDATE_MIN_FAILURES', 5),
    'candidate_limit' => env('IP_BLOCKING_CANDIDATE_LIMIT', 10),
];
