<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Models\LoginAttempt;

final class LoginThrottle
{
    public function tooManyFailures(string $ip): bool
    {
        $windowMinutes = (int) Config::get('auth.ip_window_minutes', 15);
        $since = date('Y-m-d H:i:s', time() - ($windowMinutes * 60));

        return LoginAttempt::countFailuresSince($ip, $since) >= (int) Config::get('auth.ip_max_failures', 20);
    }

    public function record(string $ip, ?string $identifierHash, bool $success): void
    {
        LoginAttempt::record($ip, $identifierHash, $success);
    }

    public function recordFailure(string $ip, ?string $identifierHash): void
    {
        $this->record($ip, $identifierHash, false);
    }
}
