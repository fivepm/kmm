<?php

declare(strict_types=1);

use App\Core\Env;

return [
    'pin_length' => 6,
    'pending_ttl' => 300,
    'max_pin_attempts' => 5,
    'lock_minutes' => 15,
    'ip_max_failures' => 20,
    'ip_window_minutes' => 15,
    'session_key' => '_auth_principal',
    'pending_key' => '_auth_pending',
    'csrf_key' => '_csrf_token',
    'flash_key' => '_flash',
    'remember' => [
        'cookie_name' => 'kmm_remember',
        'grace_seconds' => 60,
        'pin_confirm_ttl' => 900,
        'default_peserta_days' => 90,
        'default_user_days' => 30,
    ],
    'webauthn' => [
        'rp_id' => Env::get('WEBAUTHN_RP_ID', 'localhost'),
        'rp_name' => Env::get('WEBAUTHN_RP_NAME', 'Aplikasi KMM'),
        'origin' => rtrim(Env::get('WEBAUTHN_ORIGIN', 'http://localhost'), '/'),
        'challenge_ttl' => 300,
        'challenge_key' => '_webauthn_challenge',
    ],
];
