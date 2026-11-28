<?php
/**
 * Local dev — camapro-web.local đóng vai trò như camapro.vn (frontend + proxy).
 * Backend API thật: camapro.local (DOMAIN_API).
 */
return [
    'domain_api' => 'https://camapro.local/api',
    'x_app_key' => 'Oap4hLwMuASkwg4tZbfHgfqisdkXe',

    'require_browser_origin' => true,
    'allowed_origins' => [
        'http://localhost:28473',
        'http://127.0.0.1:28473',
        'https://camapro-web.local',
        'http://camapro-web.local',
    ],

    // Dev local: nới lỏng để Vite proxy không cần /api/gate
    'require_sec_fetch' => false,
    'require_gate_token' => false,

    'recaptcha_secret' => '6LfSNwYsAAAAAEVD4sBFX3Xw5M0eJ1FkWB8NF_N9',
    'recaptcha_min_score' => 0.5,
    'forward_client_ip' => true,
    'curl_ssl_verify' => false, // MAMP/local — bật true trên production

    'rate_limits' => [
        'register' => ['max' => 20, 'window_seconds' => 3600],
        'resentcode' => ['max' => 20, 'window_seconds' => 3600],
    ],
];
