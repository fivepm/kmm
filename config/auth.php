<?php

declare(strict_types=1);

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
];
