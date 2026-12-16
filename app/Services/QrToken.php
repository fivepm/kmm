<?php

declare(strict_types=1);

namespace App\Services;

final class QrToken
{
    public static function generate(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function hash(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }
}
